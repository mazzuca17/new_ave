<?php

namespace App\Services;

use App\Models\SchoolUser;
use App\Models\SchoolUserRolePeriod;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class InstitutionRoleService
{
    public function asignar(User $user, SchoolUser $membership, string $roleName, array $attributes = []): SchoolUserRolePeriod
    {
        return $this->asignarRol($user, $membership, $roleName, $attributes, false);
    }

    public function asignarAdministradorPorDesignacion(User $user, SchoolUser $membership, \App\Models\DesignacionAdministrativa $designacion): SchoolUserRolePeriod
    {
        $designacion = \App\Models\DesignacionAdministrativa::whereKey($designacion->id)->lockForUpdate()->firstOrFail();
        abort_unless($designacion->estado === 'aceptada' && $designacion->destinatario_id === $user->id
            && $designacion->school_id === $membership->school_id && auth()->id() === $user->id && $user->hasVerifiedEmail()
            && $designacion->token_hash && $designacion->token_expires_at && $designacion->token_expires_at->gt(now())
            && (int) $designacion->token_version === \App\Models\Schools::findOrFail($membership->school_id)->version_institucional
            && app(InstitutionContextService::class)->esSuperadmin(User::findOrFail($designacion->solicitada_por)), 403);
        return $this->asignarRol($user, $membership, 'Colegio', ['starts_at' => now()->startOfSecond(), 'created_by' => $user->id,
            'reason' => 'Aceptación de designación administrativa '.$designacion->id], true);
    }

    private function asignarRol(User $user, SchoolUser $membership, string $roleName, array $attributes, bool $recuperacion): SchoolUserRolePeriod
    {
        return DB::transaction(function () use ($user, $membership, $roleName, $attributes, $recuperacion) {
            $escuela = \App\Models\Schools::whereKey($membership->school_id)->lockForUpdate()->firstOrFail();
            abort_unless($escuela->estaOperativa() || ($recuperacion && $roleName === 'Colegio'), 403, 'La institución no está operativa.');
            $membership = SchoolUser::query()->lockForUpdate()->findOrFail($membership->id);
            $reservado = strcasecmp(trim($roleName), 'Superadmin') === 0
                || Role::where('name', 'Superadmin')->where('name', $roleName)->exists();
            abort_unless((int) $membership->user_id === (int) $user->id && !$reservado, 403, 'No se puede asignar ese rol a la membresía indicada.');
            $this->validarMembresia($membership);

            $registrar = app(PermissionRegistrar::class);
            $anterior = $registrar->getPermissionsTeamId();
            $registrar->setPermissionsTeamId($membership->school_id);

            try {
                $role = $this->obtenerRolInstitucional($roleName, config('auth.defaults.guard'), $membership->school_id);
                $periodo = SchoolUserRolePeriod::crearVigencia($membership, $role->id, array_merge([
                    'starts_at' => now(),
                    'reason' => 'Asignacion institucional',
                ], $attributes));

                $user->unsetRelation('roles');
                $user->assignRole($role);

                return $periodo;
            } finally {
                $registrar->setPermissionsTeamId($anterior);
                $user->unsetRelation('roles');
                $user->unsetRelation('permissions');
            }
        });
    }

    public function revocar(User $user, SchoolUser $membership, int $roleId, ?string $reason = null, string $estado = SchoolUserRolePeriod::ESTADO_REVOCADA): void
    {
        abort_unless(in_array($estado, [SchoolUserRolePeriod::ESTADO_REVOCADA, SchoolUserRolePeriod::ESTADO_FINALIZADA], true), 422);
        DB::transaction(function () use ($user, $membership, $roleId, $reason, $estado) {
            app(CicloInstitucionalService::class)->protegerAdministrador($membership, $roleId);
            $membership = SchoolUser::query()->lockForUpdate()->findOrFail($membership->id);
            abort_unless((int) $membership->user_id === (int) $user->id, 403, 'El usuario no corresponde a la membresía indicada.');
            $periodo = SchoolUserRolePeriod::query()
                ->where('school_user_id', $membership->id)
                ->where('role_id', $roleId)
                ->where('status', SchoolUserRolePeriod::ESTADO_ACTIVA)
                ->lockForUpdate()
                ->where(function ($query) {
                    $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
                })
                ->where(function ($query) {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
                })
                ->latest('starts_at')
                ->firstOrFail();

            $periodo->update([
                'status' => $estado,
                'ends_at' => now(),
                'ended_by' => auth()->id(),
                'reason' => $reason ?: $periodo->reason,
            ]);

            $registrar = app(PermissionRegistrar::class);
            $anterior = $registrar->getPermissionsTeamId();
            $registrar->setPermissionsTeamId($membership->school_id);

            try {
                $role = Role::query()->where('id', $roleId)->where('team_id', $membership->school_id)->firstOrFail();
                $user->unsetRelation('roles');
                $user->removeRole($role);
            } finally {
                $registrar->setPermissionsTeamId($anterior);
                $user->unsetRelation('roles');
                $user->unsetRelation('permissions');
            }
        });
    }

    private function obtenerRolInstitucional(string $roleName, string $guardName, int $schoolId): Role
    {
        $role = Role::query()
            ->where('team_id', $schoolId)
            ->where('name', $roleName)
            ->where('guard_name', $guardName)
            ->first();

        if ($role) {
            return $role;
        }

        $catalogo = Role::query()
            ->where('team_id', InstitutionContextService::TEAM_GLOBAL)
            ->where('name', $roleName)
            ->where('guard_name', $guardName)
            ->firstOrFail();

        $role = Role::create([
            'team_id' => $schoolId,
            'name' => $catalogo->name,
            'guard_name' => $catalogo->guard_name,
            'display_name' => $catalogo->display_name,
            'description' => $catalogo->description,
        ]);
        $role->permissions()->sync($catalogo->permissions->modelKeys());

        return $role;
    }

    private function validarMembresia(SchoolUser $membership): void
    {
        if ($membership->status !== SchoolUser::ESTADO_ACTIVA || !$membership->periodoActivo()->exists()) {
            abort(403, 'La membresia institucional no esta vigente.');
        }
    }
}

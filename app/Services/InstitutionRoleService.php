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
        return DB::transaction(function () use ($user, $membership, $roleName, $attributes) {
            $membership = SchoolUser::query()->lockForUpdate()->findOrFail($membership->id);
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

    public function revocar(User $user, SchoolUser $membership, int $roleId, ?string $reason = null): void
    {
        DB::transaction(function () use ($user, $membership, $roleId, $reason) {
            $membership = SchoolUser::query()->lockForUpdate()->findOrFail($membership->id);
            $periodo = SchoolUserRolePeriod::query()
                ->where('school_user_id', $membership->id)
                ->where('role_id', $roleId)
                ->where('status', SchoolUserRolePeriod::ESTADO_ACTIVA)
                ->lockForUpdate()
                ->where(function ($query) {
                    $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
                })
                ->where(function ($query) {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>=', now());
                })
                ->latest('starts_at')
                ->firstOrFail();

            $periodo->update([
                'status' => SchoolUserRolePeriod::ESTADO_REVOCADA,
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

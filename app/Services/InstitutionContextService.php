<?php

namespace App\Services;

use App\Models\SchoolUser;
use App\Models\SchoolUserRolePeriod;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class InstitutionContextService
{
    public const TEAM_GLOBAL = 0;
    public const SESSION_SCHOOL = 'institution_context.school_id';
    public const SESSION_ROLE = 'institution_context.role_id';
    public const SESSION_TOKEN = 'institution_context.token';
    public const SESSION_PERIOD = 'institution_context.role_period_id';
    public const SESSION_VERSION = 'institution_context.institution_version';

    public function contextosValidos(User $user): Collection
    {
        return $user->memberships()
            ->where('status', SchoolUser::ESTADO_ACTIVA)
            ->with(['school', 'periods', 'rolePeriods.role'])
            ->get()
            ->filter(function (SchoolUser $membership) {
                return $membership->school->estaOperativa() && $this->membresiaVigente($membership);
            })
            ->flatMap(function (SchoolUser $membership) use ($user) {
                return $membership->rolePeriods
                    ->filter(function (SchoolUserRolePeriod $period) use ($membership, $user) {
                        return $period->status === SchoolUserRolePeriod::ESTADO_ACTIVA
                            && SchoolUserRolePeriod::estaVigenteAhora($period->starts_at, $period->ends_at)
                            && $this->perfilVigente($membership, $period->role->name)
                            && ($period->role->name !== 'Padre' || $this->responsabilidadVigente($membership, $period->id))
                            && (int) $period->role->team_id === (int) $membership->school_id
                            && DB::table('model_has_roles')
                                ->where('team_id', $membership->school_id)
                                ->where('role_id', $period->role_id)
                                ->where('model_id', $user->id)
                                ->where('model_type', User::class)
                                ->exists();
                    })
                    ->map(function (SchoolUserRolePeriod $period) use ($membership) {
                        return [
                            'school_id' => (int) $membership->school_id,
                            'school' => $membership->school,
                            'role_id' => (int) $period->role_id,
                            'role' => $period->role,
                            'membership_id' => (int) $membership->id,
                            'role_period_id' => (int) $period->id,
                            'institution_version' => (int) $membership->school->version_institucional,
                        ];
                    });
            })
            ->values();
    }

    public function obtenerContexto(User $user): ?array
    {
        $schoolId = session(self::SESSION_SCHOOL);
        $roleId = session(self::SESSION_ROLE);

        if (!$schoolId || !$roleId) {
            return null;
        }

        return $this->contextosValidos($user)
            ->first(function (array $contexto) use ($schoolId, $roleId) {
                return (int) $contexto['school_id'] === (int) $schoolId
                    && (int) $contexto['role_id'] === (int) $roleId
                    && (int) session(self::SESSION_PERIOD) === $contexto['role_period_id']
                    && (int) session(self::SESSION_VERSION) === $contexto['institution_version'];
            });
    }

    public function establecer(array $contexto): void
    {
        session([
            self::SESSION_SCHOOL => $contexto['school_id'],
            self::SESSION_ROLE => $contexto['role_id'],
            self::SESSION_TOKEN => bin2hex(random_bytes(32)),
            self::SESSION_PERIOD => $contexto['role_period_id'] ?? null,
            self::SESSION_VERSION => $contexto['institution_version'] ?? null,
        ]);
    }

    public function limpiar(): void
    {
        session()->forget([
            self::SESSION_SCHOOL,
            self::SESSION_ROLE,
            self::SESSION_TOKEN,
            self::SESSION_PERIOD,
            self::SESSION_VERSION,
        ]);
    }

    public function esSuperadmin(User $user): bool
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.team_id', self::TEAM_GLOBAL)
            ->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.model_type', User::class)
            ->where('roles.team_id', self::TEAM_GLOBAL)
            ->where('roles.name', 'Superadmin')
            ->exists();
    }

    public function establecerTeam(User $user): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(
            $this->esSuperadmin($user) ? self::TEAM_GLOBAL : (int) session(self::SESSION_SCHOOL)
        );
        $user->unsetRelation('roles');
        $user->unsetRelation('permissions');
    }

    public function rolActivo(?User $user): ?string
    {
        if (!$user) {
            return null;
        }

        if ($this->esSuperadmin($user)) {
            return 'Superadmin';
        }

        return optional(request()->attributes->get('institution_context')['role'] ?? null)->name;
    }

    public function validarSolicitud(
        User $user,
        $schoolId,
        $roleId = null,
        $token = null,
        bool $requiereToken = false
    ): void
    {
        if ($schoolId !== null && ((!is_int($schoolId) && !is_string($schoolId)) || (string) $schoolId !== (string) session(self::SESSION_SCHOOL))) {
            abort(409, 'El contexto institucional de la solicitud esta desactualizado.');
        }

        if ($roleId !== null && ((!is_int($roleId) && !is_string($roleId)) || (string) $roleId !== (string) session(self::SESSION_ROLE))) {
            abort(409, 'El rol activo de la solicitud esta desactualizado.');
        }

        if ($requiereToken && (!is_string($token) || $token === '' || !hash_equals((string) session(self::SESSION_TOKEN), $token))) {
            abort(409, 'El contexto institucional de la solicitud esta desactualizado.');
        }
    }

    private function membresiaVigente(SchoolUser $membership): bool
    {
        return $membership->periods->contains(function ($periodo) {
            return $periodo->status === \App\Models\SchoolUserPeriod::ESTADO_ACTIVA
                && \App\Models\SchoolUserPeriod::estaVigenteAhora($periodo->starts_at, $periodo->ends_at);
        });
    }

    private function perfilVigente(SchoolUser $membership, string $rol): bool
    {
        $perfil = $rol === 'Alumno' ? $membership->student : ($rol === 'Docente' ? $membership->docente : null);
        if (!$perfil) { return true; }
        return $perfil->periodoAbierto()->where('estado', 'activa')->where('inicio', '<=', now())->exists();
    }

    private function responsabilidadVigente(SchoolUser $membership, int $periodo): bool
    {
        if (!DB::table('roles_responsabilidades')->where('role_period_id', $periodo)->exists()) { return true; }
        return \App\Models\ResponsabilidadAlumno::where('school_user_id', $membership->id)->get()->contains(function ($r) {
            return app(ResponsabilidadAlumnoService::class)->efectiva($r, false);
        });
    }
}

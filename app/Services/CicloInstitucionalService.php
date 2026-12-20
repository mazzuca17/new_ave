<?php

namespace App\Services;

use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserRolePeriod;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CicloInstitucionalService
{
    public const PERMISO_ADMINISTRAR = 'administrar institución';

    public function autorizar(Request $request): void
    {
        abort_unless(app(InstitutionContextService::class)->esSuperadmin($request->user()), 403);
        app(ResponsabilidadAlumnoService::class)->contexto($request);
    }

    public function crear(Request $request): Schools
    {
        $this->autorizar($request);
        $datos = $request->validate(['name_school' => 'required|string|max:255', 'description' => 'required|string|max:10000',
            'email' => 'prohibited', 'user_id' => 'prohibited']);
        return DB::transaction(function () use ($request, $datos) {
            $escuela = Schools::create(['name' => $datos['name_school'], 'description' => $datos['description'], 'estado' => 'suspendida']);
            $this->auditar($escuela, $request->user()->id, 'crear', null, 'Pendiente de configuración y designación administrativa', (string) Str::uuid(), hash('sha256', $escuela->id.'|alta'));
            return $escuela;
        });
    }

    public function cambiarEstado(Request $request, int $id): Schools
    {
        $this->autorizar($request);
        $datos = $request->validate(['operacion' => 'required|in:suspender,cerrar,activar,reabrir', 'motivo' => 'required|string|max:255',
            'version' => 'required|integer|min:1', 'operacion_id' => 'required|uuid', 'confirmar' => 'required|accepted']);
        abort_unless(trim($datos['motivo']) !== '', 422, 'Indicá el motivo de la transición.');
        return DB::transaction(function () use ($request, $id, $datos) {
            $escuela = Schools::whereKey($id)->lockForUpdate()->firstOrFail();
            $huella = hash('sha256', json_encode([$id,$request->user()->id,$datos]));
            $anterior = DB::table('operaciones_instituciones')->where('id', $datos['operacion_id'])->first();
            if ($anterior) { abort_unless(hash_equals($anterior->huella, $huella), 409); return $escuela; }
            abort_unless($escuela->version_institucional === (int) $datos['version'], 409, 'La institución cambió; actualizá la pantalla.');
            $destino = ['suspender' => 'suspendida','cerrar' => 'cerrada','activar' => 'activa','reabrir' => 'activa'][$datos['operacion']];
            abort_if($destino === $escuela->estado, 409, 'La institución ya tiene ese estado.');
            abort_if(($escuela->estado === 'cerrada' && $datos['operacion'] !== 'reabrir')
                || ($datos['operacion'] === 'reabrir' && $escuela->estado !== 'cerrada'), 409, 'La transición no corresponde al estado actual.');
            if ($destino === 'activa') {
                abort_unless($this->administradores($escuela)->isNotEmpty(), 409, 'Se requiere al menos un administrador operativo.');
            }
            $estadoAnterior = $escuela->estado;
            $escuela->estado = $destino;
            $escuela->version_institucional++;
            $escuela->save();
            $this->auditar($escuela, $request->user()->id, $datos['operacion'], $estadoAnterior, $datos['motivo'], $datos['operacion_id'], $huella);
            return $escuela;
        }, 3);
    }

    public function administradores(Schools $escuela)
    {
        return SchoolUser::where('school_id', $escuela->id)->where('status', 'activa')->with(['user','rolePeriods.role'])->get()
            ->filter(function ($m) use ($escuela) {
                return !app(InstitutionContextService::class)->esSuperadmin($m->user)
                    && (int) $m->user->school_id === (int) $escuela->id && $m->user->hasVerifiedEmail()
                    && $m->periodoActivo()->exists() && $m->rolePeriods->contains(function ($p) use ($m, $escuela) {
                    return $p->role->name === 'Colegio' && $p->role->guard_name === config('auth.defaults.guard')
                        && $p->role->team_id === $escuela->id && $p->status === 'activa'
                        && SchoolUserRolePeriod::estaVigenteAhora($p->starts_at, $p->ends_at)
                        && DB::table('role_has_permissions')->join('permissions','permissions.id','=','role_has_permissions.permission_id')
                            ->where('role_id',$p->role_id)->where('permissions.name',self::PERMISO_ADMINISTRAR)->where('permissions.guard_name','web')->exists()
                        && DB::table('model_has_roles')->where('team_id',$escuela->id)->where('role_id',$p->role_id)
                            ->where('model_id',$m->user_id)->where('model_type',User::class)->exists();
                });
            });
    }

    public function protegerAdministrador(SchoolUser $membresia, ?int $rolId = null): void
    {
        $escuela = Schools::whereKey($membresia->school_id)->lockForUpdate()->firstOrFail();
        if (!$escuela->estaOperativa()) { return; }
        if ($rolId && !DB::table('roles')->where('id',$rolId)->where('name','Colegio')->exists()) { return; }
        $administradores = $this->administradores($escuela);
        abort_if($administradores->count() === 1 && $administradores->first()->id === $membresia->id,
            409, 'No se puede retirar al último administrador operativo de una institución activa.');
    }

    public function restaurarPermiso(Request $request, int $id): void
    {
        $this->autorizar($request);
        $datos = $request->validate(['motivo' => 'required|string|max:255', 'confirmar' => 'required|accepted']);
        abort_unless(trim($datos['motivo']) !== '', 422);
        DB::transaction(function () use ($request, $id, $datos) {
            $escuela = Schools::whereKey($id)->lockForUpdate()->firstOrFail();
            $rol = \Spatie\Permission\Models\Role::where('team_id',$id)->where('name','Colegio')->where('guard_name','web')->lockForUpdate()->firstOrFail();
            $rol->givePermissionTo(self::PERMISO_ADMINISTRAR);
            $this->auditar($escuela,$request->user()->id,'recuperar_permiso',$escuela->estado,$datos['motivo'],(string) Str::uuid(),
                hash('sha256',$rol->id.'|permiso'),['role_id'=>$rol->id,'permiso'=>self::PERMISO_ADMINISTRAR]);
        },3);
    }

    public function auditar(Schools $escuela, ?int $actor, string $accion, ?string $anterior, string $motivo, string $id, string $huella, array $datos = []): void
    {
        DB::table('operaciones_instituciones')->insert(['id' => $id, 'school_id' => $escuela->id, 'responsable_id' => $actor,
            'operacion' => $accion, 'estado_anterior' => $anterior, 'estado_nuevo' => $escuela->estado,
            'version' => $escuela->version_institucional, 'fecha' => now(), 'motivo' => $motivo, 'huella' => $huella, 'datos' => json_encode($datos)]);
    }
}

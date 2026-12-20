<?php

namespace App\Services;

use App\Models\Profesors;
use App\Models\SchoolUser;
use App\Models\SchoolUserRolePeriod;
use App\Models\Students;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class VigenciaPerfilService
{
    public const PERMISO = 'gestionar vigencia de perfiles';

    public function perfil(string $tipo, int $id, int $institucion)
    {
        abort_unless(in_array($tipo, ['alumno', 'docente'], true), 404);
        $clase = $tipo === 'alumno' ? Students::class : Profesors::class;
        return $clase::where('school_id', $institucion)->findOrFail($id);
    }

    public function operar(Request $request, string $tipo, int $id, ?string $accion = null): array
    {
        if ($accion) { $request->merge(['operacion' => $accion]); }
        $datos = $request->validate([
            'operacion' => 'required|in:baja,suspender,reincorporar,traslado,revocar_rol,restituir_rol',
            'motivo' => 'required|string|max:255', 'periodo_id' => 'required|integer|min:1',
            'operacion_id' => 'required|uuid', 'school_id' => 'prohibited', 'user_id' => 'prohibited',
            'school_user_id' => 'prohibited', 'fecha' => 'prohibited',
        ]);
        abort_unless(trim($datos['motivo']) !== '', 422, 'Indicá el motivo de la operación.');
        return DB::transaction(function () use ($request, $tipo, $id, $datos) {
            app(InstitutionContextService::class)->validarSolicitud($request->user(),
                $request->input('context_school_id', $request->header('X-Context-School')),
                $request->input('context_role_id', $request->header('X-Context-Role')),
                $request->input('context_token') ?: $request->header('X-Context-Token'), true);
            $contexto = app(InvitacionInstitucionalService::class)->autorizarAdministrador($request, self::PERMISO);
            $referencia = $this->perfil($tipo, $id, $contexto['school_id']);
            $usuario = User::where('id', $referencia->user_id)->lockForUpdate()->firstOrFail();
            $membresia = SchoolUser::where('id', $referencia->school_user_id)->lockForUpdate()->firstOrFail();
            $perfil = $referencia->newQuery()->whereKey($referencia->id)->lockForUpdate()->firstOrFail();
            abort_unless($membresia->user_id === $usuario->id && $membresia->school_id === $contexto['school_id'], 403);
            $huella = hash('sha256', json_encode([$tipo, $id, $datos['operacion'], $datos['motivo'], (int) $datos['periodo_id'], $request->user()->id]));
            $anterior = DB::table('operaciones_perfiles')->where('id', $datos['operacion_id'])->lockForUpdate()->first();
            if ($anterior) {
                abort_unless(hash_equals($anterior->huella, $huella), 409, 'La referencia de operación ya fue utilizada.');
                return ['referencia' => $anterior->id, 'message' => 'La operación ya estaba registrada.'];
            }
            $periodos = $perfil->periodos()->orderBy('inicio')->orderBy('id')->lockForUpdate()->get();
            $periodo = $periodos->last();
            abort_unless($periodo && $periodo->id === (int) $datos['periodo_id'], 409, 'La vigencia del perfil cambió; actualizá la pantalla.');
            $abiertos = $periodos->whereNull('fin');
            abort_if($abiertos->count() > 1, 409, 'El historial de vigencias requiere revisión.');
            $previo = null;
            foreach ($periodos as $vigencia) {
                abort_if(($vigencia->fin && $vigencia->fin->lt($vigencia->inicio))
                    || ($previo && (!$previo->fin || $previo->fin->gt($vigencia->inicio))), 409,
                    'El historial de vigencias requiere revisión.');
                $previo = $vigencia;
            }
            $fecha = now()->startOfSecond();
            abort_if($periodo->inicio->gt($fecha) || ($periodo->fin && $periodo->fin->gt($fecha)), 409, 'La vigencia tiene fechas futuras.');
            $rolNombre = $tipo === 'alumno' ? 'Alumno' : 'Docente';
            $rol = Role::where('team_id', $contexto['school_id'])->where('name', $rolNombre)->where('guard_name', 'web')->lockForUpdate()->first();
            abort_unless($rol, 409, 'El rol institucional del perfil requiere revisión.');
            $registros = ['inscripciones' => [], 'asignaciones' => []];
            $accion = $datos['operacion'];
            if (in_array($accion, ['reincorporar', 'restituir_rol'], true)) {
                if ($accion === 'reincorporar') {
                    abort_unless($periodo->estado === 'suspendida' || $periodo->fin, 409, 'El perfil ya se encuentra activo.');
                } else {
                    abort_unless($periodo->estado === 'activa' && !$periodo->fin, 409, 'El perfil requiere una reincorporación.');
                }
                abort_unless($membresia->status === 'activa' && $membresia->periodoActivo()->lockForUpdate()->exists(), 409,
                    'La membresía requiere una operación independiente; no se reactiva automáticamente.');
                $vigente = $this->rolVigente($membresia, $rol->id);
                abort_if($vigente, 409, 'Existe un rol vigente incompatible con la reincorporación.');
                if ($accion === 'reincorporar') {
                    $this->cerrar($periodo, $fecha, $request->user()->id, $datos['motivo']);
                    $perfil->periodos()->create([
                        'estado' => 'activa', 'inicio' => $fecha, 'motivo' => $datos['motivo'], 'created_by' => $request->user()->id,
                    ]);
                }
                try {
                    app(InstitutionRoleService::class)->asignar($usuario, $membresia, $rolNombre, [
                        'starts_at' => $fecha, 'created_by' => $request->user()->id, 'reason' => $datos['motivo'],
                    ]);
                } catch (\InvalidArgumentException $e) {
                    abort(409, 'La vigencia del rol requiere revisión antes de reincorporar.');
                }
            } else {
                abort_unless(!$periodo->fin && in_array($periodo->estado, ['activa', 'suspendida'], true), 409, 'El período del perfil ya finalizó.');
                abort_if($accion === 'traslado' && $tipo !== 'alumno', 422, 'El traslado corresponde a alumnos.');
                abort_if($accion === 'suspender' && $periodo->estado === 'suspendida', 409, 'El perfil ya está suspendido.');
                $vigente = $this->rolVigente($membresia, $rol->id);
                if ($vigente) {
                    app(InstitutionRoleService::class)->revocar($usuario, $membresia, $rol->id, $datos['motivo'],
                        $accion === 'revocar_rol' ? 'revocada' : 'finalizada');
                } else {
                    $this->retirarAsignacionRol($usuario, $membresia, $rol->id);
                }
                if ($accion !== 'revocar_rol') {
                    $this->cerrar($periodo, $fecha, $request->user()->id, $datos['motivo']);
                    if ($tipo === 'alumno') {
                        app(ResponsabilidadAlumnoService::class)->finalizarPorPerfil($perfil, $request->user()->id, $datos['motivo']);
                    }
                    if ($accion === 'suspender') {
                        $perfil->periodos()->create([
                            'estado' => 'suspendida', 'inicio' => $fecha, 'motivo' => $datos['motivo'], 'created_by' => $request->user()->id,
                        ]);
                    }
                    if ($tipo === 'alumno' && in_array($accion, ['baja', 'traslado'], true)) {
                        $inscripciones = $perfil->inscripciones()->where('status', 'cursando')->lockForUpdate()->get();
                        foreach ($inscripciones as $inscripcion) {
                            $curso = $inscripcion->academicYearCourse;
                            abort_unless($curso && $curso->Cursos && $curso->AcademicYear
                                && $curso->Cursos->school_id === $contexto['school_id']
                                && $curso->AcademicYear->school_id === $contexto['school_id'], 409,
                                'Una inscripción tiene referencias institucionales inconsistentes.');
                            $inscripcion->update(['status' => 'retirado']);
                            $registros['inscripciones'][] = $inscripcion->id;
                        }
                    }
                    if ($tipo === 'docente') {
                        $asignaciones = DB::table('subject_teacher')->where('teacher_id', $perfil->id)->whereNull('finalizada_at')->lockForUpdate()->get();
                        foreach ($asignaciones as $asignacion) {
                            abort_unless(DB::table('materias')->where('id', $asignacion->subject_courses_id)->where('school_id', $contexto['school_id'])->exists(),
                                409, 'Una asignación tiene referencias institucionales inconsistentes.');
                            DB::table('subject_teacher')->where('id', $asignacion->id)->update([
                                'finalizada_at' => $fecha, 'finalizada_por' => $request->user()->id, 'motivo_finalizacion' => $datos['motivo'],
                            ]);
                            $registros['asignaciones'][] = $asignacion->id;
                        }
                    }
                }
            }
            DB::table('operaciones_perfiles')->insert([
                'id' => $datos['operacion_id'], 'periodo_id' => $periodo->id, 'responsable_id' => $request->user()->id,
                'operacion' => $accion, 'motivo' => $datos['motivo'], 'fecha' => $fecha,
                'huella' => $huella, 'registros_afectados' => json_encode($registros),
            ]);
            return ['referencia' => $datos['operacion_id'], 'message' => 'La operación institucional quedó registrada.'];
        }, 3);
    }

    private function cerrar($periodo, $fecha, int $responsable, string $motivo): void
    {
        if (!$periodo->fin) {
            $periodo->update(['fin' => $fecha, 'estado' => $periodo->estado === 'suspendida' ? 'suspendida' : 'finalizada',
                'ended_by' => $responsable, 'motivo_cierre' => $motivo]);
        }
    }

    private function rolVigente(SchoolUser $membresia, int $rol)
    {
        $periodos = $membresia->rolePeriods()->where('role_id', $rol)->lockForUpdate()->get();
        $vigentes = $periodos->filter(function ($periodo) {
            return $periodo->status === 'activa' && SchoolUserRolePeriod::estaVigenteAhora($periodo->starts_at, $periodo->ends_at);
        });
        abort_if($vigentes->count() > 1, 409, 'La vigencia del rol requiere revisión.');
        return $vigentes->first();
    }

    private function retirarAsignacionRol(User $usuario, SchoolUser $membresia, int $rol): void
    {
        $registrar = app(\Spatie\Permission\PermissionRegistrar::class);
        $anterior = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($membresia->school_id);
        try {
            $usuario->unsetRelation('roles');
            $usuario->removeRole(Role::findOrFail($rol));
        } finally {
            $registrar->setPermissionsTeamId($anterior);
            $usuario->unsetRelation('roles');
            $usuario->unsetRelation('permissions');
        }
    }
}

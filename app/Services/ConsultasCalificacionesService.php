<?php

namespace App\Services;

use App\Models\ResponsabilidadAlumno;
use App\Notifications\CalificacionesNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConsultasCalificacionesService
{
    private $cierres;
    private $anuales;
    private $acceso;

    public function __construct(CierresCalificacionesService $cierres, ResultadosAnualesService $anuales, AccesoInstitucionalService $acceso)
    {
        $this->cierres = $cierres;
        $this->anuales = $anuales;
        $this->acceso = $acceso;
    }

    public function alumnos($usuario, $rol, $institucion, $conNombres = false)
    {
        $consulta = DB::table('students')->where('students.school_id', $institucion);
        if ($rol === 'Alumno') {
            return $consulta->where('user_id', $usuario->id)->pluck('id');
        }
        $responsabilidades = ResponsabilidadAlumno::where('school_id', $institucion)
            ->where('destinatario_id', $usuario->id)->where('estado', 'aceptada')->get();
        $servicio = app(ResponsabilidadAlumnoService::class);
        $consulta->whereIn('students.id', $responsabilidades->filter(fn ($r) => $servicio->efectiva($r))->pluck('student_id'));
        return $conNombres
            ? $consulta->join('users', 'users.id', '=', 'students.user_id')->orderBy('users.name')->pluck('users.name', 'students.id')
            : $consulta->pluck('id');
    }

    public function historial($institucion)
    {
        return DB::table('operaciones_calificaciones as operacion')
            ->leftJoin('users as usuario', 'usuario.id', '=', 'operacion.usuario_id')
            ->where('operacion.school_id', $institucion)
            ->whereIn('accion', ['publicacion', 'correccion_publicada', 'retiro_publicacion', 'visibilidad_cursada'])
            ->orderBy('operacion.id')->get(['operacion.*', 'usuario.name as autor'])->each(function ($evento) {
                $evento->datos = json_decode($evento->datos, true);
                $evento->grupo = $evento->datos['curso_id'].'-'.$evento->datos['periodo_id'];
            });
    }

    public function avisoVigente($usuario, $datos)
    {
        $evento = $this->historial($datos['school_id'])->where('grupo', $datos['grupo'])->last();
        return $evento && $evento->id == $datos['publicacion']
            && $this->alumnos($usuario, $datos['rol'], $datos['school_id'])->intersect(array_column($evento->datos['filas'], 'alumno_id'))->isNotEmpty();
    }

    private function concepto($escala, $valor)
    {
        return collect($escala['conceptos'] ?? [])->firstWhere('valor', $valor)['label'] ?? $valor;
    }

    private function detalle($resultado, $anual)
    {
        $detalle = [];
        if (!$anual) {
            foreach ($resultado['detalle'] as $evaluacion) {
                $estado = ucfirst(str_replace('_', ' ', $evaluacion['estado'] ?? 'pendiente'));
                $detalle[] = $evaluacion['nombre'].' · '.($evaluacion['valor'] ?? $estado);
            }
            return $detalle;
        }
        foreach ($resultado['objetivos'] as $objetivo) {
            $texto = $objetivo['nombre'].' · '.($this->concepto($objetivo['escala'], $objetivo['original']) ?? 'Pendiente');
            if ($objetivo['cantidad']) {
                $texto .= ' · Recuperatorio ('.$objetivo['cantidad'].') '.($this->concepto($objetivo['escala'], $objetivo['recuperatorio']) ?? 'Pendiente');
                $texto .= ' · Resultado '.($this->concepto($objetivo['escala'], $objetivo['valor']) ?? 'Pendiente');
            }
            $detalle[] = $texto;
        }
        return $detalle;
    }

    public function borradores($rol, $alumnos = null)
    {
        $grupos = [];
        $contextos = $this->cierres->contextos($rol)->get();
        foreach ($contextos->groupBy('materia_ciclo') as $periodos) {
            $primero = $periodos->first();
            $permitidos = $alumnos ? $this->cierres->alumnos($primero)->whereIn('alumno.id', $alumnos)->pluck('alumno.id') : null;
            if ($permitidos && $permitidos->isEmpty()) {
                continue;
            }
            $anual = clone $primero;
            $anual->periodo_id = 0;
            $anual->periodo = 'Anual';
            foreach ($periodos->push($anual) as $contexto) {
                $esAnual = !$contexto->periodo_id;
                if ($esAnual && $alumnos) {
                    continue;
                }
                $grupo = $contexto->curso_id.'-'.$contexto->periodo_id;
                if (!isset($grupos[$grupo])) {
                    $grupos[$grupo] = [
                        'ciclo_id' => $contexto->ciclo_id, 'curso_id' => $contexto->curso_id, 'periodo_id' => $contexto->periodo_id,
                        'ciclo' => $contexto->ciclo, 'curso' => $contexto->curso, 'periodo' => $contexto->periodo,
                        'filas' => [], 'cierres' => [], 'cerrado' => true, 'version' => 0,
                    ];
                }
                if ($esAnual) {
                    $consulta = $this->anuales->consultar($contexto->materia_ciclo);
                    $cerrado = $consulta['cerrado'];
                    $version = optional($consulta['historial']->where('accion', 'cierre_anual')->last())->id;
                    $resumen = $consulta['resumen'];
                } else {
                    $estado = $this->cierres->estado($contexto);
                    $cerrado = $estado->cerrado;
                    $version = $estado->version;
                    $resumen = $this->cierres->resultadosVigentes($contexto, $estado);
                }
                $grupos[$grupo]['cerrado'] = $grupos[$grupo]['cerrado'] && $cerrado && $version;
                $grupos[$grupo]['cierres'][] = $version;
                if ($alumnos && $cerrado) {
                    continue;
                }
                foreach ($resumen['filas'] as $id => $fila) {
                    $alumnoId = $esAnual ? $id : $fila['id'];
                    if ($permitidos && !$permitidos->contains($alumnoId)) {
                        continue;
                    }
                    $resultado = $esAnual ? $fila : $fila['resultado'];
                    $nota = $esAnual ? $this->concepto($resumen['escala'], $resultado['valor'])
                        : ($resultado['concepto']['label'] ?? $resultado['promedio'] ?? null);
                    $grupos[$grupo]['filas'][] = [
                        'alumno_id' => $alumnoId, 'alumno' => $fila['nombre'],
                        'materia_id' => $contexto->materia_id, 'materia' => $contexto->materia,
                        'nota' => $nota, 'situacion' => $resultado['situacion'],
                        'detalle' => $this->detalle($resultado, $esAnual),
                    ];
                }
            }
        }
        return collect($grupos);
    }

    public function publicar($entrada)
    {
        $institucion = $this->acceso->institucion();
        DB::transaction(function () use ($institucion, $entrada) {
            DB::table('schools')->where('id', $institucion->id)->lockForUpdate()->first();
            $historial = $this->historial($institucion->id);
            $accion = $entrada['accion'];
            if ($accion === 'visibilidad_cursada') {
                $visible = (bool) $entrada['visible'];
                if ($visible !== ($historial->where('accion', $accion)->last()->datos['visible'] ?? false)) {
                    $this->cierres->registrar(null, $accion, ['datos' => json_encode(['curso_id' => 0, 'periodo_id' => 0, 'visible' => $visible])]);
                }
                return;
            }
            $grupo = $entrada['grupo'];
            $eventos = $historial->where('grupo', $grupo);
            $ultimo = $eventos->last();
            abort_unless(($ultimo->id ?? 0) == $entrada['ultimo'], 409, 'La publicación cambió. Volvé a consultar.');
            $vigente = $ultimo && $ultimo->accion !== 'retiro_publicacion';
            if ($accion === 'retiro_publicacion') {
                abort_unless($vigente, 409);
                $datos = array_intersect_key($ultimo->datos, array_flip(['curso_id', 'periodo_id', 'ciclo_id', 'version', 'curso', 'periodo', 'ciclo']));
            } else {
                $datos = $this->borradores('Colegio')->get($grupo);
                abort_unless($datos, 404);
                if (!$datos['cerrado'] || !$datos['filas']) {
                    throw ValidationException::withMessages(['grupo' => 'Todas las materias deben tener un cierre registrado y el curso debe tener resultados.']);
                }
                if ($vigente && $ultimo->datos['cierres'] === $datos['cierres']) {
                    return;
                }
                $accion = $vigente ? 'correccion_publicada' : 'publicacion';
                if ($vigente && empty($entrada['motivo'])) {
                    throw ValidationException::withMessages(['motivo' => 'Indicá el motivo de la corrección.']);
                }
                $datos['version'] = ($ultimo->datos['version'] ?? 0) + 1;
                $datos['institucion'] = $institucion->name;
                $datos['logo'] = BoletinesPdfService::logo($institucion);
            }
            $id = $this->cierres->registrar(null, $accion, [
                'ciclo_id' => $datos['ciclo_id'], 'motivo' => $entrada['motivo'] ?? null,
                'datos' => json_encode($datos, JSON_THROW_ON_ERROR),
            ]);
            if ($accion !== 'retiro_publicacion') {
                $this->avisar($institucion->id, $datos, $grupo, $id);
            }
        });
    }

    private function avisar($institucion, $datos, $grupo, $id)
    {
        $alumnos = collect($datos['filas'])->pluck('alumno_id')->unique();
        foreach ($this->acceso->usuarios($institucion) as $usuario) {
            foreach (['Alumno', 'Padre'] as $rol) {
                if (!$usuario->roles->contains('name', $rol) || $this->alumnos($usuario, $rol, $institucion)->intersect($alumnos)->isEmpty()) {
                    continue;
                }
                $usuario->notify(new CalificacionesNotification([
                    'school_id' => $institucion, 'rol' => $rol, 'publicacion' => $id, 'grupo' => $grupo,
                    'title' => 'Boletín publicado · '.$datos['curso'].' · '.$datos['periodo'].' · Versión '.$datos['version'],
                    'icon' => 'fa-book', 'url' => route('consultas.calificaciones'),
                ]));
            }
        }
    }
}

<?php

namespace App\Services;

use App\Models\AcademicYears;
use App\Models\Evaluacion;
use App\Models\Grades;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CierresCalificacionesService
{
    private $acceso;
    private $institucion;

    public function __construct(AccesoInstitucionalService $acceso, ?int $institucion = null)
    {
        $this->acceso = $acceso;
        $this->institucion = $institucion;
    }

    private function institucion()
    {
        return $this->institucion ?? $this->acceso->institucion()->id;
    }

    public function contextos(?string $rol = null)
    {
        $institucion = $this->institucion();
        return DB::table('subject_academic_courses as vinculacion')
            ->join('materias as materia', 'materia.id', '=', 'vinculacion.materia_id')
            ->join('academic_year_courses as curso_ciclo', 'curso_ciclo.id', '=', 'vinculacion.academic_year_course_id')
            ->join('cursos as curso', 'curso.id', '=', 'curso_ciclo.course_id')
            ->join('academic_years as ciclo', 'ciclo.id', '=', 'curso_ciclo.academic_year_id')
            ->join('academic_periods as periodo', 'periodo.academic_years_id', '=', 'ciclo.id')
            ->whereIn('materia.id', $this->acceso->materias(null, $rol, $institucion))
            ->whereColumn('materia.curso_id', 'curso.id')
            ->where('curso.school_id', $institucion)
            ->where('ciclo.school_id', $institucion)
            ->where('ciclo.status', AcademicYears::STATUS_ACTIVE)
            ->select('vinculacion.id as materia_ciclo', 'curso_ciclo.id as curso_id', 'curso.name as curso',
                'ciclo.id as ciclo_id', 'ciclo.name as ciclo', 'materia.nombre as materia',
                'periodo.id as periodo_id', 'periodo.name as periodo', 'materia.id as materia_id',
                'periodo.inicio_carga', 'periodo.limite_carga', 'periodo.politica', 'periodo.permitir_pendientes', 'periodo.cerrado_at')
            ->orderBy('ciclo.name')->orderBy('curso.name')->orderBy('materia.nombre')->orderBy('periodo.orden');
    }

    public function alumnos($contexto)
    {
        return DB::table('student_enrollments as matricula')
            ->join('students as alumno', 'alumno.id', '=', 'matricula.student_id')
            ->join('users as usuario', 'usuario.id', '=', 'alumno.user_id')
            ->where('matricula.academic_year_course_id', $contexto->curso_id)
            ->where('matricula.status', 'cursando')
            ->where('alumno.school_id', $this->institucion())
            ->select('alumno.id', 'usuario.name as nombre')->distinct()->orderBy('usuario.name')->orderBy('alumno.id');
    }

    public function evaluaciones($contexto)
    {
        return Evaluacion::where('subject_academic_course_id', $contexto->materia_ciclo)
            ->where('academic_period_id', $contexto->periodo_id)->orderBy('id');
    }

    public function planilla($contexto)
    {
        $alumnos = $this->alumnos($contexto)->get();
        $evaluaciones = $this->evaluaciones($contexto)->get();
        $notas = Grades::whereIn('evaluacion_id', $evaluaciones->pluck('id'))
            ->whereIn('student_id', $alumnos->pluck('id'))
            ->where('academic_period_id', $contexto->periodo_id)
            ->where('academic_year_course_materia_id', $contexto->materia_ciclo)
            ->get()->keyBy(function ($nota) {
                return $nota->student_id.'-'.$nota->evaluacion_id;
            });
        $resultados = (new ResultadosAcademicosService())->calcular($alumnos->pluck('id'), $evaluaciones, $notas);
        return compact('alumnos', 'evaluaciones', 'notas', 'resultados');
    }

    public function periodo(int $id)
    {
        return DB::table('academic_periods')->where('id', $id)
            ->whereIn('academic_years_id', AcademicYears::where('school_id', $this->institucion())
                ->where('status', AcademicYears::STATUS_ACTIVE)->select('id'))
            ->lockForUpdate()->first() ?? abort(404);
    }

    public function contexto(Request $request, bool $bloquear = true)
    {
        $datos = $request->validate(['materia_ciclo' => 'required|integer', 'periodo' => 'required|integer']);
        if ($bloquear) {
            $this->periodo($datos['periodo']);
        }
        $consulta = $this->contextos()->where('vinculacion.id', $datos['materia_ciclo'])
            ->where('periodo.id', $datos['periodo']);
        return ($bloquear ? $consulta->lockForUpdate() : $consulta)->first() ?? abort(404);
    }

    public function destinatarios($contexto)
    {
        $institucion = $this->institucion();
        $usuarios = $this->acceso->usuarios($institucion);
        $docentes = $usuarios->filter(fn ($usuario) => $usuario->getRelation('roles')->contains('name', 'Docente')
            && $this->acceso->materias($usuario, 'Docente', $institucion)->contains($contexto->materia_id));
        $colegio = $usuarios->filter(fn ($usuario) => $usuario->getRelation('roles')->contains('name', 'Colegio'));
        return compact('docentes', 'colegio');
    }

    public function registrar($contexto, string $accion, array $datos = [])
    {
        $id = DB::table('operaciones_calificaciones')->insertGetId($datos + [
            'school_id' => $this->institucion(), 'periodo_id' => $contexto->periodo_id ?? null,
            'materia_ciclo' => $contexto->materia_ciclo ?? null, 'usuario_id' => auth()->id(),
            'accion' => $accion, 'created_at' => now(),
        ]);
        return $id;
    }

    public function avisar($contexto, string $mensaje, array $roles)
    {
        $destinatarios = $this->destinatarios($contexto);
        foreach ($roles as $rol) {
            foreach ($destinatarios[$rol] as $usuario) {
                $usuario->notify(new \App\Notifications\CalificacionesNotification([
                    'school_id' => $this->institucion(), 'materia_id' => $contexto->materia_id,
                    'rol' => $rol === 'docentes' ? 'Docente' : 'Colegio',
                    'title' => $mensaje.' · '.$contexto->materia.' · '.$contexto->curso.' · '.$contexto->periodo,
                    'icon' => 'fa-book',
                    'url' => route($rol === 'docentes' ? 'docente.calificaciones.index' : 'school.cierres.index', [
                        'periodo' => $contexto->periodo_id, 'materia_ciclo' => $contexto->materia_ciclo,
                    ]),
                ]));
            }
        }
    }

    public function operaciones($contexto)
    {
        $consulta = DB::table('operaciones_calificaciones')->where('operaciones_calificaciones.school_id', $this->institucion())
            ->where('periodo_id', $contexto->periodo_id ?? null)->where('materia_ciclo', $contexto->materia_ciclo ?? null);
        return isset($contexto->periodo_id) ? $consulta : $consulta->where('ciclo_id', $contexto->ciclo_id ?? null);
    }

    public function estado($contexto)
    {
        $operaciones = $this->operaciones($contexto)->orderByDesc('id')->get();
        $cierre = $operaciones->first(fn ($fila) => in_array($fila->accion, ['cierre', 'reapertura']));
        $reabierto = optional($cierre)->accion === 'reapertura';
        $cerrado = !$reabierto && ($contexto->cerrado_at || $cierre);
        $vigentes = $operaciones->takeUntil(fn ($fila) => $fila->accion === 'cierre');
        $resueltas = $vigentes->pluck('solicitud_id');
        $solicitud = $vigentes->first(fn ($fila) => $fila->accion === 'solicitud' && !$resueltas->contains($fila->id));
        $prorroga = $vigentes->where('accion', 'aprobacion')->max('fecha_limite');
        $limite = max($contexto->limite_carga, $prorroga);
        $hoy = today()->toDateString();
        $vencido = $limite && $limite < $hoy;
        $puedeSolicitar = !$cerrado && !$reabierto && $vencido && $contexto->politica === 'excepciones' && !$solicitud;
        $editable = false;
        if ($cerrado) {
            $nombre = 'Cerrado';
        } elseif ($reabierto) {
            $nombre = 'Reabierto';
            $editable = true;
        } elseif ($contexto->inicio_carga > $hoy) {
            $nombre = 'Carga aún no habilitada';
        } elseif ($vencido) {
            $editable = $contexto->politica === 'flexible';
            $nombre = $editable ? 'Plazo vencido · carga habilitada' : 'Plazo vencido';
        } else {
            $nombre = $prorroga > $contexto->limite_carga ? 'Prórroga vigente' : 'Abierto';
            $editable = true;
        }
        $version = $cerrado ? optional($cierre)->id : null;
        return (object) compact('version', 'nombre', 'cerrado', 'editable', 'limite', 'solicitud', 'puedeSolicitar', 'vencido', 'reabierto');
    }

    public function recordatorios()
    {
        foreach ($this->contextos('Colegio')->get() as $fila) {
            DB::transaction(function () use ($fila) {
                $this->periodo($fila->periodo_id);
                $contexto = $this->contextos('Colegio')->where('periodo.id', $fila->periodo_id)
                    ->where('vinculacion.id', $fila->materia_ciclo)->lockForUpdate()->first();
                if (!$contexto) {
                    return;
                }
                $estado = $this->estado($contexto);
                if ($estado->cerrado || $estado->reabierto || !$estado->limite
                    || $estado->limite > today()->addDays(2)->toDateString()) {
                    return;
                }
                $accion = $estado->vencido ? 'pendiente' : 'recordatorio';
                if ($this->operaciones($contexto)->where('accion', $accion)->where('fecha_limite', $estado->limite)->exists()
                    || $this->completo($this->resumen($contexto))) {
                    return;
                }
                $this->registrar($contexto, $accion, ['fecha_limite' => $estado->limite]);
                $mensaje = $estado->vencido ? 'Carga pendiente con plazo vencido' : 'Vencimiento de carga el '.$estado->limite;
                $this->avisar($contexto, $mensaje, $estado->vencido ? ['docentes', 'colegio'] : ['docentes']);
            });
        }
    }

    public function verificarCarga($contexto)
    {
        $estado = $this->estado($contexto);
        if (!$estado->editable) {
            throw ValidationException::withMessages(['periodo' => $estado->nombre]);
        }
    }

    public function resumen($contexto, $planilla = null)
    {
        $planilla = $planilla ?? $this->planilla($contexto);
        $evaluaciones = $planilla['evaluaciones'];
        $reglas = $evaluaciones->contains(fn ($fila) => array_filter(ResultadosAcademicosService::faltantes($fila->escala)));
        $pendientes = $incompletos = 0;
        $filas = [];
        foreach ($planilla['alumnos'] as $alumno) {
            $resultado = $planilla['resultados'][$alumno->id] ?? ['situacion' => 'pendiente', 'detalle' => []];
            $pendientes += $evaluaciones->isEmpty() ? 1 : collect($resultado['detalle'])->where('estado', 'pendiente')->count();
            $incompletos += $resultado['situacion'] === 'pendiente' ? 1 : 0;
            $filas[] = ['id' => $alumno->id, 'nombre' => $alumno->nombre, 'resultado' => $resultado];
        }
        $total = count($filas);
        $resueltos = $total - $incompletos;
        $permitido = $contexto->permitir_pendientes || (!$reglas && !$incompletos && !$pendientes && $total);
        $huella = hash('sha256', json_encode([$filas, $evaluaciones, $planilla['notas'], $contexto]));
        $escala = optional($evaluaciones->first())->escala;
        return compact('huella', 'filas', 'reglas', 'pendientes', 'incompletos', 'total', 'resueltos', 'permitido', 'escala');
    }
    public function completo(array $resumen)
    {
        return !$resumen['reglas'] && !$resumen['incompletos'] && !$resumen['pendientes'] && $resumen['total'];
    }

    public function resultadosVigentes($contexto, $estado)
    {
        return $estado->version
            ? json_decode($this->operaciones($contexto)->where('id', $estado->version)->value('datos'), true)
            : $this->resumen($contexto);
    }
}

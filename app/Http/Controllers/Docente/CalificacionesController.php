<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Models\AcademicYears;
use App\Models\Evaluacion;
use App\Models\Grades;
use App\Models\GradingSchemes;
use App\Services\AccesoInstitucionalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CalificacionesController extends Controller
{
    private $acceso;

    public function __construct(AccesoInstitucionalService $acceso)
    {
        $this->acceso = $acceso;
    }

    private function contextos()
    {
        $institucion = $this->acceso->institucion()->id;
        return DB::table('subject_academic_courses as vinculacion')
            ->join('materias as materia', 'materia.id', '=', 'vinculacion.materia_id')
            ->join('academic_year_courses as curso_ciclo', 'curso_ciclo.id', '=', 'vinculacion.academic_year_course_id')
            ->join('cursos as curso', 'curso.id', '=', 'curso_ciclo.course_id')
            ->join('academic_years as ciclo', 'ciclo.id', '=', 'curso_ciclo.academic_year_id')
            ->join('academic_periods as periodo', 'periodo.academic_years_id', '=', 'ciclo.id')
            ->whereIn('materia.id', $this->acceso->materias())
            ->whereColumn('materia.curso_id', 'curso.id')
            ->where('curso.school_id', $institucion)
            ->where('ciclo.school_id', $institucion)
            ->where('ciclo.status', AcademicYears::STATUS_ACTIVE)
            ->select('vinculacion.id as materia_ciclo', 'curso_ciclo.id as curso_id', 'curso.name as curso',
                'ciclo.id as ciclo_id', 'ciclo.name as ciclo', 'materia.nombre as materia',
                'periodo.id as periodo_id', 'periodo.name as periodo')
            ->orderBy('ciclo.name')->orderBy('curso.name')->orderBy('materia.nombre')->orderBy('periodo.orden');
    }

    private function contexto(Request $request)
    {
        $datos = $request->validate(['materia_ciclo' => 'required|integer', 'periodo' => 'required|integer']);
        $consulta = $this->contextos()->where('vinculacion.id', $datos['materia_ciclo'])
            ->where('periodo.id', $datos['periodo']);
        if ($request->isMethod('post')) {
            $consulta->lockForUpdate();
        }
        return $consulta->first() ?? abort(404);
    }

    private function alumnos($contexto)
    {
        return DB::table('student_enrollments as matricula')
            ->join('students as alumno', 'alumno.id', '=', 'matricula.student_id')
            ->join('users as usuario', 'usuario.id', '=', 'alumno.user_id')
            ->where('matricula.academic_year_course_id', $contexto->curso_id)
            ->where('matricula.status', 'cursando')
            ->where('alumno.school_id', $this->acceso->institucion()->id)
            ->select('alumno.id', 'usuario.name as nombre')->distinct()->orderBy('usuario.name')->orderBy('alumno.id');
    }

    private function evaluaciones($contexto)
    {
        return Evaluacion::where('subject_academic_course_id', $contexto->materia_ciclo)
            ->where('academic_period_id', $contexto->periodo_id)->orderBy('id');
    }

    private function esquemas()
    {
        return GradingSchemes::where('school_id', $this->acceso->institucion()->id)->where('activo', true);
    }

    private function escala(GradingSchemes $esquema): array
    {
        return [
            'nombre' => $esquema->name,
            'criterios' => collect($esquema->ponderaciones)->pluck('nombre')->all(),
            'minimo' => $esquema->min_grade,
            'maximo' => $esquema->max_grade,
            'conceptos' => $esquema->use_letter_range
                ? $esquema->detalles()->where('status', 'activo')->get(['valor', 'label'])->toArray()
                : [],
        ];
    }

    public function index(Request $request)
    {
        $contextos = $this->contextos()->get();
        $contexto = $request->hasAny(['materia_ciclo', 'periodo']) ? $this->contexto($request) : null;
        $alumnos = $evaluaciones = $notas = $esquemas = collect();
        $escala = null;
        if ($contexto) {
            $alumnos = $this->alumnos($contexto)->get();
            $evaluaciones = $this->evaluaciones($contexto)->get();
            $escala = optional($evaluaciones->first())->escala;
            if (!$escala) {
                $esquemas = $this->esquemas()->orderBy('name')->get()->mapWithKeys(function ($esquema) {
                    return [$esquema->id => $this->escala($esquema)];
                });
            }
            $notas = Grades::whereIn('evaluacion_id', $evaluaciones->pluck('id'))
                ->whereIn('student_id', $alumnos->pluck('id'))
                ->where('academic_period_id', $contexto->periodo_id)
                ->where('academic_year_course_materia_id', $contexto->materia_ciclo)
                ->get()->keyBy(function ($nota) {
                    return $nota->student_id.'-'.$nota->evaluacion_id;
                });
        }
        return view('docente.calificaciones', compact('contextos', 'contexto', 'alumnos', 'evaluaciones', 'escala', 'esquemas', 'notas'));
    }

    public function evaluacion(Request $request)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:120',
            'criterio' => 'nullable|string|max:255',
            'esquema' => 'required|integer',
        ]);
        return DB::transaction(function () use ($datos, $request) {
            $contexto = $this->contexto($request);
            $primera = $this->evaluaciones($contexto)->first();
            $esquema = $this->esquemas()->lockForUpdate()->findOrFail($datos['esquema']);
            abort_if($primera && $primera->grading_scheme_id != $esquema->id, 409, 'El esquema del período ya fue definido.');
            $escala = $primera ? $primera->escala : $this->escala($esquema);
            $criterio = $datos['criterio'] ?? null;
            if ($escala['criterios'] ? !in_array($criterio, $escala['criterios'], true) : $criterio !== null) {
                throw ValidationException::withMessages(['criterio' => 'Seleccioná un criterio del esquema.']);
            }
            if ($this->evaluaciones($contexto)->where('nombre', $datos['nombre'])->exists()) {
                throw ValidationException::withMessages(['nombre' => 'Ya existe una evaluación con ese nombre.']);
            }
            $evaluacion = new Evaluacion();
            $evaluacion->subject_academic_course_id = $contexto->materia_ciclo;
            $evaluacion->academic_period_id = $contexto->periodo_id;
            $evaluacion->grading_scheme_id = $esquema->id;
            $evaluacion->nombre = $datos['nombre'];
            $evaluacion->criterio = $criterio;
            $evaluacion->escala = $escala;
            $evaluacion->save();
            return response()->json(['id' => $evaluacion->id], 201);
        });
    }

    public function guardar(Request $request)
    {
        $datos = $request->validate([
            'notas' => 'required|array|min:1',
            'notas.*.alumno' => 'required|integer|min:1',
            'notas.*.evaluacion' => 'required|integer|min:1',
            'notas.*.version' => 'required|integer|min:0',
            'notas.*.valor' => 'required|string|max:255',
            'notas.*.observaciones' => 'nullable|string|max:255',
        ]);
        return DB::transaction(function () use ($request, $datos) {
            $contexto = $this->contexto($request);
            $alumnos = $this->alumnos($contexto)->pluck('alumno.id')->flip();
            $evaluaciones = $this->evaluaciones($contexto)->get()->keyBy('id');
            $guardadas = Grades::whereIn('evaluacion_id', $evaluaciones->keys())
                ->whereIn('student_id', $alumnos->keys())->lockForUpdate()->get()
                ->keyBy(function ($nota) {
                    return $nota->student_id.'-'.$nota->evaluacion_id;
                });
            $versiones = [];
            foreach ($datos['notas'] as $indice => $fila) {
                $evaluacion = $evaluaciones->get($fila['evaluacion']);
                abort_unless($evaluacion && $alumnos->has($fila['alumno']), 403);
                $clave = $fila['alumno'].'-'.$evaluacion->id;
                if (isset($versiones[$clave])) {
                    throw ValidationException::withMessages(["notas.$indice.valor" => 'La celda está repetida.']);
                }
                $nota = $guardadas->get($clave) ?: new Grades();
                abort_if($nota->exists && ($nota->academic_period_id != $contexto->periodo_id
                    || $nota->academic_year_course_materia_id != $contexto->materia_ciclo), 403);
                abort_if((int) $nota->version !== (int) $fila['version'], 409,
                    'Otra persona modificó esta calificación. Revisá la versión actual antes de volver a guardar.');
                $nota->student_id = $fila['alumno'];
                $nota->evaluacion_id = $evaluacion->id;
                $nota->academic_year_course_materia_id = $contexto->materia_ciclo;
                $nota->academic_period_id = $contexto->periodo_id;
                $nota->observations = $nota->observations ?? '';
                if (array_key_exists('observaciones', $fila)) {
                    $nota->observations = $fila['observaciones'] ?? '';
                }
                $this->asignarValor($nota, $evaluacion->escala, $fila['valor'], $indice);
                $nota->version = (int) $nota->version + 1;
                $nota->save();
                $versiones[$clave] = $nota->version;
            }
            return response()->json(['versiones' => $versiones]);
        });
    }

    private function asignarValor(Grades $nota, array $escala, string $valor, int $indice): void
    {
        if ($escala['conceptos']) {
            if (!in_array($valor, array_column($escala['conceptos'], 'valor'), true)) {
                throw ValidationException::withMessages(["notas.$indice.valor" => 'Elegí un concepto de la escala.']);
            }
            $nota->concepto = $valor;
            $nota->grade_value = null;
            return;
        }
        $valor = str_replace(',', '.', $valor);
        if (!preg_match('/^-?\d+(\.\d{1,2})?$/D', $valor) || $valor < $escala['minimo'] || $valor > $escala['maximo']) {
            throw ValidationException::withMessages(["notas.$indice.valor" => 'Ingresá una nota entre '.$escala['minimo'].' y '.$escala['maximo'].' con hasta dos decimales.']);
        }
        $nota->grade_value = $valor;
        $nota->concepto = null;
    }
}

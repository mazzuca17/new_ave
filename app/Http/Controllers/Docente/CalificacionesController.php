<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Services\CierresCalificacionesService;
use App\Models\Evaluacion;
use App\Models\Grades;
use App\Models\GradingSchemes;
use App\Services\AccesoInstitucionalService;
use App\Services\ResultadosAcademicosService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CalificacionesController extends Controller
{
    private $acceso;
    private $cierres;

    public function __construct(AccesoInstitucionalService $acceso, CierresCalificacionesService $cierres)
    {
        $this->acceso = $acceso;
        $this->cierres = $cierres;
    }

    private function contexto(Request $request, bool $bloquear = true)
    {
        $escritura = $bloquear && $request->isMethod('post');
        $contexto = $this->cierres->contexto($request, $escritura);
        if ($escritura) {
            $this->cierres->verificarCarga($contexto);
        }
        return $contexto;
    }

    private function esquemas()
    {
        return GradingSchemes::where('school_id', $this->acceso->institucion()->id)->where('activo', true);
    }

    private function escala(GradingSchemes $esquema): array
    {
        return [
            'nombre' => $esquema->name,
            'ponderaciones' => $esquema->ponderaciones ?? [],
            'aprobacion' => $esquema->passing_grade,
            'decimales' => $esquema->decimales,
            'redondeo' => $esquema->redondeo,
            'criterios' => collect($esquema->ponderaciones)->pluck('nombre')->all(),
            'minimo' => $esquema->min_grade,
            'maximo' => $esquema->max_grade,
            'conceptos' => $esquema->use_letter_range
                ? $esquema->detalles()->where('status', 'activo')->get(['valor', 'label', 'aprueba'])->toArray()
                : [],
        ];
    }

    public function index(Request $request)
    {
        $contextos = $this->cierres->contextos()->get();
        $contexto = $request->hasAny(['materia_ciclo', 'periodo']) ? $this->contexto($request) : null;
        $alumnos = $evaluaciones = $notas = $esquemas = collect();
        $escala = $estado = $resumen = null;
        $resultados = [];
        if ($contexto) {
            $planilla = $this->cierres->planilla($contexto);
            extract($planilla);
            $estado = $this->cierres->estado($contexto);
            $resumen = $estado->version ? $this->cierres->resultadosVigentes($contexto, $estado)
                : $this->cierres->resumen($contexto, $planilla);
            $escala = optional($evaluaciones->first())->escala;
            if (!$escala) {
                $esquemas = $this->esquemas()->orderBy('name')->get()->mapWithKeys(function ($esquema) {
                    return [$esquema->id => $this->escala($esquema)];
                });
            }
        }
        return view('docente.calificaciones', compact('resumen', 'estado', 'resultados', 'contextos', 'contexto', 'alumnos', 'evaluaciones', 'escala', 'esquemas', 'notas'));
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
            $esquema = $this->esquemas()->lockForUpdate()->findOrFail($datos['esquema']);
            $primera = $this->cierres->evaluaciones($contexto)->lockForUpdate()->first();
            abort_if($primera && $primera->grading_scheme_id != $esquema->id, 409, 'El esquema del período ya fue definido.');
            $escala = $primera ? $primera->escala : $this->escala($esquema);
            $criterio = $datos['criterio'] ?? null;
            if ($escala['criterios'] ? !in_array($criterio, $escala['criterios'], true) : $criterio !== null) {
                throw ValidationException::withMessages(['criterio' => 'Seleccioná un criterio del esquema.']);
            }
            if ($this->cierres->evaluaciones($contexto)->where('nombre', $datos['nombre'])->exists()) {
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
        if ($request->has('resultado')) {
            return $this->guardarConcepto($request);
        }
        return $this->procesarNotas($request, true);
    }

    public function previsualizar(Request $request)
    {
        return $this->procesarNotas($request, false);
    }

    private function procesarNotas(Request $request, bool $persistir)
    {
        $datos = $request->validate([
            'notas' => 'required|array|min:1',
            'notas.*.alumno' => 'required|integer|min:1',
            'notas.*.evaluacion' => 'required|integer|min:1',
            'notas.*.version' => 'required|integer|min:0',
            'notas.*.estado' => 'nullable|in:pendiente,ausente,no_evaluable',
            'notas.*.valor' => 'required_without:notas.*.estado|nullable|string|max:255',
            'notas.*.observaciones' => 'nullable|string|max:255',
        ]);
        return DB::transaction(function () use ($request, $datos, $persistir) {
            $contexto = $this->contexto($request, $persistir);
            $alumnos = $this->cierres->alumnos($contexto)->pluck('alumno.id')->flip();
            $evaluaciones = $this->cierres->evaluaciones($contexto)->get()->keyBy('id');
            $guardadas = Grades::whereIn('evaluacion_id', $evaluaciones->keys())
                ->whereIn('student_id', $alumnos->keys())
                ->when($persistir, fn ($consulta) => $consulta->lockForUpdate())->get()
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
                $nota->estado = $fila['estado'] ?? null;
                if ($nota->estado) {
                    if (isset($fila['valor'])) {
                        throw ValidationException::withMessages(["notas.$indice.valor" => 'Elegí una calificación o un estado.']);
                    }
                    if ($nota->estado === 'no_evaluable' && empty(trim($fila['observaciones'] ?? ''))) {
                        throw ValidationException::withMessages(["notas.$indice.observaciones" => 'Justificá por qué la evaluación no es evaluable.']);
                    }
                    $nota->concepto = $nota->grade_value = null;
                } else {
                    $this->asignarValor($nota, $evaluacion->escala, $fila['valor'], $indice);
                }
                $guardadas->put($clave, $nota);
                $nota->version = (int) $nota->version + 1;
                if ($persistir) {
                    $nota->save();
                }
                $versiones[$clave] = $nota->version;
            }
            $guardadas = $guardadas->filter(fn ($nota) => $nota->academic_period_id == $contexto->periodo_id
                && $nota->academic_year_course_materia_id == $contexto->materia_ciclo);
            $resultados = (new ResultadosAcademicosService())->calcular($alumnos->keys(), $evaluaciones, $guardadas);
            return response()->json($persistir ? compact('versiones', 'resultados') : compact('resultados'));
        });
    }

    private function guardarConcepto(Request $request)
    {
        $datos = $request->validate([
            'resultado.alumno' => 'required|integer|min:1',
            'resultado.concepto' => 'required|string|max:255',
            'resultado.revision' => 'required|string|size:64',
        ])['resultado'];

        return DB::transaction(function () use ($request, $datos) {
            $contexto = $this->contexto($request);
            $alumno = $datos['alumno'];
            abort_unless($this->cierres->alumnos($contexto)->where('alumno.id', $alumno)->exists(), 403);
            $evaluaciones = $this->cierres->evaluaciones($contexto)->get();
            $primera = $evaluaciones->first();
            abort_unless($primera && in_array($datos['concepto'], array_column($primera->escala['conceptos'], 'valor'), true), 422);
            $notas = Grades::whereIn('evaluacion_id', $evaluaciones->pluck('id'))
                ->where('student_id', $alumno)->where('academic_period_id', $contexto->periodo_id)
                ->where('academic_year_course_materia_id', $contexto->materia_ciclo)
                ->lockForUpdate()->get()->keyBy(fn ($nota) => $alumno.'-'.$nota->evaluacion_id);

            $servicio = new ResultadosAcademicosService();
            $resultado = $servicio->calcular(collect([$alumno]), $evaluaciones, $notas)[$alumno];
            abort_unless($resultado['completo'] && $resultado['revision'] === $datos['revision'], 409,
                'Las calificaciones cambiaron o están incompletas. Revisá la planilla.');
            DB::table('resultados_conceptuales')->updateOrInsert(
                ['evaluacion_id' => $primera->id, 'student_id' => $alumno],
                ['concepto' => $datos['concepto'], 'revision' => $datos['revision']]
            );
            return response()->json(['resultados' => $servicio->calcular(collect([$alumno]), $evaluaciones, $notas)]);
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

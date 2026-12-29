<?php

namespace App\Http\Controllers\Schools;

use App\Http\Controllers\Controller;
use App\Models\Evaluacion;
use App\Models\GradingSchemes;
use App\Services\AccesoInstitucionalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GradingSchemeController extends Controller
{
    private function esquemas()
    {
        return GradingSchemes::where('school_id', app(AccesoInstitucionalService::class)->institucion()->id);
    }

    public function index()
    {
        $esquemas = $this->esquemas()->with('detalles')->orderByDesc('activo')->orderBy('name')->get();
        $historicas = request()->ajax() ? collect() : $this->historicas()->get()
            ->unique(fn ($fila) => $fila->subject_academic_course_id . ':' . $fila->academic_period_id)
            ->filter(function ($fila) {
                $fila->faltantes = $this->faltantes($fila->escala);
                return array_filter($fila->faltantes);
            });
        return view(request()->ajax() ? 'school.grading_schemes.registros' : 'school.grading_schemes.index', compact('esquemas', 'historicas'));
    }

    private function historicas()
    {
        $institucion = app(AccesoInstitucionalService::class)->institucion()->id;
        return Evaluacion::join('subject_academic_courses as vinculo', 'vinculo.id', '=', 'evaluaciones.subject_academic_course_id')
            ->join('materias as materia', 'materia.id', '=', 'vinculo.materia_id')
            ->join('academic_year_courses as curso_ciclo', 'curso_ciclo.id', '=', 'vinculo.academic_year_course_id')
            ->join('cursos as curso', 'curso.id', '=', 'curso_ciclo.course_id')
            ->join('academic_periods as periodo', 'periodo.id', '=', 'evaluaciones.academic_period_id')
            ->join('academic_years as ciclo', 'ciclo.id', '=', 'periodo.academic_years_id')
            ->whereColumn('curso_ciclo.academic_year_id', 'ciclo.id')
            ->whereColumn('materia.curso_id', 'curso.id')
            ->where('curso.school_id', $institucion)
            ->where('ciclo.school_id', $institucion)
            ->whereIn('materia.id', app(AccesoInstitucionalService::class)->materias())
            ->whereIn('evaluaciones.grading_scheme_id', $this->esquemas()->select('id'))
            ->select('evaluaciones.*', 'materia.nombre as materia', 'curso.name as curso', 'ciclo.name as ciclo', 'periodo.name as periodo')
            ->orderBy('evaluaciones.id');
    }

    private function faltantes(array $escala): array
    {
        $conceptos = array_filter($escala['conceptos'], fn ($concepto) => !isset($concepto['aprueba']));
        return [
            'conceptos' => $conceptos,
            'aprobacion' => !$escala['conceptos'] && !isset($escala['aprobacion']),
            'decimales' => !$escala['conceptos'] && !isset($escala['decimales']),
            'redondeo' => !$escala['conceptos'] && !isset($escala['redondeo']),
            'pesos' => $escala['criterios'] && empty($escala['ponderaciones']),
        ];
    }

    public function regularizar(Request $request, int $evaluacion)
    {
        $request->validate(['motivo' => 'required|string|max:500']);
        DB::transaction(function () use ($request, $evaluacion) {
            $referencia = $this->historicas()->findOrFail($evaluacion);
            $this->esquemas()->lockForUpdate()->findOrFail($referencia->grading_scheme_id);
            $grupo = $this->historicas()
                ->where('evaluaciones.subject_academic_course_id', $referencia->subject_academic_course_id)
                ->where('evaluaciones.academic_period_id', $referencia->academic_period_id)
                ->lockForUpdate()->get();
            abort_unless($grupo->contains('id', $evaluacion), 409);
            $antes = $grupo->first()->escala;
            abort_unless($grupo->every(fn ($fila) => $fila->escala === $antes
                && $fila->grading_scheme_id === $referencia->grading_scheme_id), 409);
            $faltantes = $this->faltantes($antes);
            abort_unless(array_filter($faltantes), 409);
            $escala = $antes;
            foreach ($faltantes as $clave => $pendiente) {
                abort_if(!$pendiente && $request->has($clave === 'pesos' ? 'ponderaciones' : $clave), 422);
            }
            if ($faltantes['decimales']) {
                $datos = $request->validate(['decimales' => 'required|integer|between:0,2']);
                $escala['decimales'] = (int) $datos['decimales'];
            }
            if ($faltantes['redondeo']) {
                $datos = $request->validate(['redondeo' => 'required|in:convencional,truncar,arriba,abajo']);
                $escala['redondeo'] = $datos['redondeo'];
            }
            if ($faltantes['conceptos']) {
                $datos = $request->validate(['conceptos' => 'required|array', 'conceptos.*' => 'required|boolean']);
                abort_unless(array_keys($faltantes['conceptos']) === array_keys($datos['conceptos']), 422);
                foreach ($datos['conceptos'] as $indice => $aprueba) {
                    $escala['conceptos'][$indice]['aprueba'] = (bool) $aprueba;
                }
            }
            if ($faltantes['aprobacion']) {
                $datos = $request->validate(['aprobacion' => 'required|numeric|regex:/^-?\d+(\.\d{1,2})?$/']);
                abort_unless($datos['aprobacion'] >= $escala['minimo'] && $datos['aprobacion'] <= $escala['maximo'], 422);
                $escala['aprobacion'] = $datos['aprobacion'];
            }
            if ($faltantes['pesos']) {
                $pesos = $this->ponderaciones($request);
                abort_unless(array_column($pesos, 'nombre') === $escala['criterios'], 422);
                $escala['ponderaciones'] = $pesos;
            }
            foreach ($grupo as $fila) {
                $fila->escala = $escala;
                $fila->save();
            }
            DB::table('regularizaciones_escalas')->insert([
                'school_id' => app(AccesoInstitucionalService::class)->institucion()->id,
                'user_id' => $request->user()->id,
                'subject_academic_course_id' => $referencia->subject_academic_course_id,
                'academic_period_id' => $referencia->academic_period_id,
                'motivo' => $request->motivo,
                'antes' => json_encode($antes, JSON_THROW_ON_ERROR),
                'despues' => json_encode($escala, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });
        return redirect()->route('school.grading_schemes.index')->with('success', 'Reglas históricas registradas.');
    }


    public function create()
    {
        return view(request()->ajax() ? 'school.grading_schemes.campos' : 'school.grading_schemes.formulario', ['esquema' => new GradingSchemes()]);
    }

    public function show(int $grading_scheme)
    {
        $esquema = $this->esquemas()->with('detalles')->findOrFail($grading_scheme);
        return view(request()->ajax() ? 'school.grading_schemes.consulta' : 'school.grading_schemes.detalle', compact('esquema'));
    }

    public function edit(int $grading_scheme)
    {
        $esquema = $this->esquemas()->where('activo', true)->with('detalles')->findOrFail($grading_scheme);
        return view(request()->ajax() ? 'school.grading_schemes.campos' : 'school.grading_schemes.formulario', compact('esquema'));
    }

    public function store(Request $request)
    {
        $esquema = new GradingSchemes();
        $esquema->school_id = app(AccesoInstitucionalService::class)->institucion()->id;
        return $this->guardar($request, $esquema);
    }

    public function update(Request $request, int $grading_scheme)
    {
        return DB::transaction(function () use ($request, $grading_scheme) {
            $esquema = $this->esquemas()->where('activo', true)->lockForUpdate()->findOrFail($grading_scheme);
            return $this->guardar($request, $esquema);
        });
    }

    public function destroy(int $grading_scheme)
    {
        $this->esquemas()->findOrFail($grading_scheme)->update(['activo' => false]);
        return redirect()->route('school.grading_schemes.index')->with('success', 'Esquema desactivado.');
    }

    public function reactivar(int $grading_scheme)
    {
        $this->esquemas()->where('activo', false)->findOrFail($grading_scheme)->update(['activo' => true]);
        return redirect()->route('school.grading_schemes.index')->with('success', 'Esquema reactivado.');
    }

    private function guardar(Request $request, GradingSchemes $esquema)
    {
        $datos = $request->validate([
            'name' => 'required|string|max:255',
            'escala' => 'required|in:numerica,conceptual',
            'decimales' => 'sometimes|integer|between:0,2',
            'redondeo' => 'sometimes|in:convencional,truncar,arriba,abajo',
            'modalidad' => 'required|in:simple,ponderado',
        ], [], ['name' => 'nombre']);
        $conceptual = $datos['escala'] === 'conceptual';
        $valores = $conceptual ? $this->valores($request) : [];
        $rango = $conceptual ? array_fill_keys(['min_grade', 'max_grade', 'passing_grade'], null) : $this->rango($request);
        $ponderaciones = $datos['modalidad'] === 'ponderado' ? $this->ponderaciones($request) : null;

        DB::transaction(function () use ($esquema, $datos, $conceptual, $rango, $ponderaciones, $valores) {
            $esquema->fill($rango + [
                'name' => $datos['name'],
                'use_letter_range' => $conceptual,
                'modalidad' => $datos['modalidad'],
                'ponderaciones' => $ponderaciones,
                'decimales' => $datos['decimales'] ?? $esquema->decimales ?? 2,
                'redondeo' => $datos['redondeo'] ?? $esquema->redondeo ?? 'convencional',
            ])->save();
            $esquema->detalles()->where('status', 'activo')->update(['status' => 'inactivo']);
            $esquema->detalles()->createMany($valores);
        });

        if ($request->ajax()) {
            return $this->index();
        }

        return redirect()->route('school.grading_schemes.index')->with('success', 'Esquema guardado.');
    }

    private function rango(Request $request): array
    {
        $regla = 'required|numeric|regex:/^-?\d{1,6}(\.\d{1,2})?$/';
        $rango = $request->validate([
            'min_grade' => $regla,
            'max_grade' => $regla,
            'passing_grade' => $regla,
        ], [], ['min_grade' => 'mínimo', 'max_grade' => 'máximo', 'passing_grade' => 'nota de aprobación']);

        if ($rango['min_grade'] >= $rango['max_grade']) {
            throw ValidationException::withMessages(['max_grade' => 'El máximo debe ser mayor que el mínimo.']);
        }
        if ($rango['passing_grade'] < $rango['min_grade'] || $rango['passing_grade'] > $rango['max_grade']) {
            throw ValidationException::withMessages(['passing_grade' => 'La nota de aprobación debe estar dentro del rango.']);
        }
        return $rango;
    }

    private function valores(Request $request): array
    {
        $datos = $request->validate([
            'valores' => 'required|array|min:2',
            'valores.*' => 'array',
            'valores.*.valor' => 'required|string|max:255|distinct:ignore_case',
            'valores.*.aprueba' => 'sometimes|boolean',
            'valores.*.label' => 'required|string|max:255|distinct:ignore_case',
        ], [], ['valores.*.valor' => 'valor', 'valores.*.label' => 'etiqueta']);

        return collect($datos['valores'])->map(function ($fila) {
            return ['valor' => $fila['valor'], 'label' => $fila['label'], 'aprueba' => $fila['aprueba'] ?? null, 'status' => 'activo'];
        })->values()->all();
    }

    private function ponderaciones(Request $request): array
    {
        $datos = $request->validate([
            'ponderaciones' => 'required|array|min:2',
            'ponderaciones.*' => 'array',
            'ponderaciones.*.nombre' => 'required|string|max:255|distinct:ignore_case',
            'ponderaciones.*.porcentaje' => 'required|numeric|gt:0|max:100|regex:/^\d+(\.\d{1,2})?$/',
        ], [], ['ponderaciones.*.nombre' => 'componente', 'ponderaciones.*.porcentaje' => 'porcentaje']);

        $total = 0;
        $ponderaciones = [];
        foreach ($datos['ponderaciones'] as $fila) {
            $centesimas = (int) round($fila['porcentaje'] * 100);
            $total += $centesimas;
            $ponderaciones[] = ['nombre' => $fila['nombre'], 'porcentaje' => $centesimas / 100];
        }
        if ($total !== 10000) {
            throw ValidationException::withMessages(['ponderaciones' => 'Los porcentajes deben sumar 100 %.']);
        }
        return $ponderaciones;
    }
}

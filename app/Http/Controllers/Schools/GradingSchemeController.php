<?php

namespace App\Http\Controllers\Schools;

use App\Http\Controllers\Controller;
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
        return view(request()->ajax() ? 'school.grading_schemes.registros' : 'school.grading_schemes.index', compact('esquemas'));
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
            'valores.*.label' => 'required|string|max:255|distinct:ignore_case',
        ], [], ['valores.*.valor' => 'valor', 'valores.*.label' => 'etiqueta']);

        return collect($datos['valores'])->map(function ($fila) {
            return ['valor' => $fila['valor'], 'label' => $fila['label'], 'status' => 'activo'];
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

<?php

namespace App\Http\Controllers\Schools;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriods;
use App\Models\AcademicYears;
use App\Services\AccesoInstitucionalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AcademicPeriodsController extends Controller
{
    private function ciclos()
    {
        return AcademicYears::where('school_id', app(AccesoInstitucionalService::class)->institucion()->id);
    }

    public function index(Request $request)
    {
        $ciclos = $this->ciclos()->orderByDesc('start_date')->get();
        $seleccion = $request->query('ciclo', old('academic_years_id', session('ciclo_periodos')));
        $ciclo = $seleccion === null ? $ciclos->first() : $ciclos->first(function ($ciclo) use ($seleccion) {
            return is_scalar($seleccion) && (string) $ciclo->id === (string) $seleccion;
        });
        abort_if($seleccion !== null && !$ciclo, 404);
        $periodos = $ciclo ? AcademicPeriods::where('academic_years_id', $ciclo->id)
            ->withCount('calificaciones')->orderBy('orden')->orderBy('id')->get() : collect();
        return view('school.academic_periods.index', compact('ciclos', 'ciclo', 'periodos'));
    }

    public function store(Request $request)
    {
        return DB::transaction(function () use ($request) {
            $request->validate(['academic_years_id' => 'required|integer'], [], ['academic_years_id' => 'ciclo']);
            $ciclo = $this->ciclos()->lockForUpdate()->findOrFail($request->academic_years_id);
            $periodo = new AcademicPeriods(['type' => 'personalizado']);
            $periodo->ciclo()->associate($ciclo);
            return $this->guardar($request, $periodo);
        });
    }

    public function update(Request $request, int $periodo)
    {
        return DB::transaction(function () use ($request, $periodo) {
            $periodo = AcademicPeriods::whereIn('academic_years_id', $this->ciclos()->select('id'))
                ->lockForUpdate()->findOrFail($periodo);
            $request->validate(['academic_years_id' => 'sometimes|required|integer|in:'.$periodo->academic_years_id]);
            if ($periodo->cerrado_at || $periodo->calificaciones()->exists()) {
                throw ValidationException::withMessages(['periodo' => 'El período tiene calificaciones y debe conservarse.']);
            }
            return $this->guardar($request, $periodo);
        });
    }

    private function guardar(Request $request, AcademicPeriods $periodo)
    {
        $ciclo = $periodo->ciclo;
        $orden = Rule::unique('academic_periods')->where('academic_years_id', $ciclo->id);
        if ($periodo->exists) {
            $orden->ignore($periodo->id);
        }
        $datos = $request->validate([
            'name' => 'required|string|max:255',
            'orden' => ['required', 'integer', 'min:1', 'max:4294967295', $orden],
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
        ], ['orden.unique' => 'Ya existe un período con ese orden en el ciclo.'], [
            'name' => 'nombre', 'start_date' => 'fecha de inicio', 'end_date' => 'fecha de finalización',
        ]);
        if ($datos['start_date'] < $ciclo->start_date || $datos['end_date'] > $ciclo->end_date) {
            throw ValidationException::withMessages(['fechas' => 'Las fechas deben estar dentro del ciclo lectivo.']);
        }
        $periodo->fill($datos)->save();
        return redirect()->route('school.academic_periods.index')
            ->with('ciclo_periodos', $ciclo->id)->with('success', 'Período guardado.');
    }
}

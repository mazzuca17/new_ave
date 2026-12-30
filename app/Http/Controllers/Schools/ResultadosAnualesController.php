<?php

namespace App\Http\Controllers\Schools;

use App\Http\Controllers\Controller;
use App\Services\ResultadosAnualesService;
use App\Services\CierresCalificacionesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ResultadosAnualesController extends Controller
{
    private $anuales;

    public function __construct(ResultadosAnualesService $anuales)
    {
        $this->anuales = $anuales;
    }

    public function exportar(Request $request, \App\Services\PlanillaCalificacionesService $servicio)
    {
        return $servicio->anual($request, $this->anuales);
    }

    public function index(Request $request, CierresCalificacionesService $cierres)
    {
        $datos = $request->validate(['materia_ciclo' => 'sometimes|required|integer']);
        $colegio = $request->routeIs('school.*');
        $listado = $this->anuales->listado();
        $reglas = $this->anuales->reglas();
        $detalle = isset($datos['materia_ciclo']) ? $this->anuales->consultar($datos['materia_ciclo']) : null;
        if ($detalle) {
            $historial = $detalle['historial'];
            $detalle['responsables'] = DB::table('users')->whereIn('id', $historial->pluck('usuario_id'))
                ->pluck('name', 'id');
            $detalle['versiones'] = $historial->where('accion', 'cierre_anual')->pluck('id')->flip();
            $periodos = $cierres->contextos()->where('vinculacion.id', $datos['materia_ciclo'])->get();
            $detalle['periodos'] = $periodos->pluck('periodo', 'periodo_id');
            $detalle['cierres'] = $periodos->keyBy('periodo_id')->map(fn ($periodo) =>
                $cierres->operaciones($periodo)->where('accion', 'cierre')->orderBy('id')->pluck('id')->flip()
            );
        }
        return view('school.anuales', compact('colegio', 'listado', 'reglas', 'detalle'));
    }

    public function configurar(Request $request)
    {
        $datos = $request->validate([
            'intentos' => 'required|integer|min:1|max:50',
            'inicio' => 'nullable|date_format:Y-m-d',
            'limite' => 'nullable|date_format:Y-m-d'.($request->filled('inicio') ? '|after_or_equal:inicio' : ''),
            'criterio' => 'required|in:mayor,ultima,promedio,minima',
            'metodo' => 'required|in:simple,ponderado',
            'pesos' => 'required_if:metodo,ponderado|array|max:50',
            'pesos.*' => 'required|numeric|gt:0|max:100',
            'minima' => 'nullable|numeric',
            'exigencia' => 'required|in:promedio,todos,ambos',
            'integradora' => 'required|boolean',
            'porcentaje' => 'required|integer|between:1,100',
            'decimales' => 'required|integer|between:0,2',
            'redondeo' => 'required|in:convencional,truncar,arriba,abajo',
            'conceptual' => 'required|in:manual,periodos',
        ]);
        $datos['pesos'] = array_values($datos['pesos'] ?? []);
        $this->anuales->configurar($datos + ['inicio' => null, 'limite' => null, 'minima' => null]);
        return back()->with('success', 'Configuración anual guardada.');
    }

    public function recuperar(Request $request)
    {
        return $this->operar($request, 'recuperatorio', [
            'filas' => 'required|array',
            'filas.*' => 'array:clave,valor,pendiente,fecha,observaciones',
            'filas.*.clave' => 'required|string|max:40',
            'filas.*.valor' => 'nullable|string|max:50',
            'filas.*.pendiente' => 'sometimes|boolean',
            'filas.*.fecha' => 'required|date_format:Y-m-d|before_or_equal:today',
            'filas.*.observaciones' => 'nullable|string|max:500',
        ]);
    }

    public function determinar(Request $request)
    {
        return $this->operar($request, 'determinacion_anual', [
            'filas' => 'required|array',
            'filas.*' => 'array:integradora,concepto,justificacion',
            'filas.*.integradora' => 'nullable|string|max:50',
            'filas.*.concepto' => 'nullable|string|max:50',
            'filas.*.justificacion' => 'nullable|string|max:500',
        ]);
    }

    public function cierre(Request $request)
    {
        return $this->operar($request, 'cierre_anual', ['confirmar' => 'accepted']);
    }

    public function reapertura(Request $request)
    {
        return $this->operar($request, 'reapertura_anual', ['motivo' => 'required|string|max:500']);
    }

    private function operar(Request $request, string $accion, array $reglas)
    {
        $datos = $request->validate($reglas + ['materia_ciclo' => 'required|integer', 'huella' => 'required|string|size:64']);
        $this->anuales->operar($datos['materia_ciclo'], $accion, $datos);
        return back()->with('success', 'Operación anual registrada.');
    }
}

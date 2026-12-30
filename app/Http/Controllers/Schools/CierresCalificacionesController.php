<?php

namespace App\Http\Controllers\Schools;

use App\Http\Controllers\Controller;
use App\Services\CierresCalificacionesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CierresCalificacionesController extends Controller
{
    private $cierres;

    public function __construct(CierresCalificacionesService $cierres)
    {
        $this->cierres = $cierres;
    }

    private function exigir($condicion, string $mensaje)
    {
        if (!$condicion) {
            throw ValidationException::withMessages(['periodo' => $mensaje]);
        }
    }

    public function exportar(Request $request, \App\Services\PlanillaCalificacionesService $servicio)
    {
        return $servicio->exportar($request);
    }

    public function index(Request $request)
    {
        $periodos = $this->cierres->contextos()->get()->unique('periodo_id')->keyBy('periodo_id');
        $periodo = $periodos->get($request->query('periodo', $periodos->keys()->first()));
        $filas = collect();
        if ($periodo) {
            $filas = $this->cierres->contextos()->where('periodo.id', $periodo->periodo_id)->get();
            foreach ($filas as $fila) {
                $fila->estado = $this->cierres->estado($fila);
                $fila->docentes = $this->cierres->destinatarios($fila)['docentes']->pluck('name')->join(', ');
                $fila->historial = $this->cierres->operaciones($fila)->leftJoin('users', 'users.id', '=', 'usuario_id')
                    ->select('operaciones_calificaciones.*', 'users.name')->orderByDesc('operaciones_calificaciones.id')->get();
                $fila->resumen = $this->cierres->resultadosVigentes($fila, $fila->estado);
            }
        }
        return view('school.cierres', compact('periodos', 'periodo', 'filas'));
    }

    private function periodo(Request $request)
    {
        $datos = $request->validate(['periodo' => 'required|integer']);
        return $this->cierres->periodo($datos['periodo']);
    }

    public function configurar(Request $request)
    {
        $datos = $request->validate([
            'inicio_carga' => 'nullable|date_format:Y-m-d',
            'limite_carga' => 'nullable|date_format:Y-m-d'.($request->filled('inicio_carga') ? '|after_or_equal:inicio_carga' : ''),
            'politica' => 'required|in:flexible,estricta,excepciones',
            'permitir_pendientes' => 'required|boolean',
        ]);
        $datos += ['inicio_carga' => null, 'limite_carga' => null];
        DB::transaction(function () use ($request, $datos) {
            $periodo = $this->periodo($request);
            $this->exigir(!$periodo->cerrado_at, 'El período tiene un cierre general.');
            DB::table('academic_periods')->where('id', $periodo->id)->update($datos);
            $this->cierres->registrar((object) ['periodo_id' => $periodo->id], 'configuracion', [
                'datos' => json_encode(['anterior' => array_intersect_key((array) $periodo, $datos), 'actual' => $datos]),
            ]);
        });
        return back()->with('success', 'Configuración guardada.');
    }

    public function cierre(Request $request)
    {
        $request->validate(['huella' => 'required|string']);
        DB::transaction(function () use ($request) {
            $contexto = $this->cierres->contexto($request);
            $estado = $this->cierres->estado($contexto);
            $this->exigir(!$estado->cerrado && ($estado->editable || $estado->vencido), 'El cierre no está habilitado.');
            $resumen = $this->cierres->resumen($contexto);
            $this->exigir($resumen['permitido'], 'Hay resultados o reglas pendientes de resolución.');
            $this->exigir(hash_equals($resumen['huella'], $request->huella), 'La planilla cambió. Revisá los resultados antes de confirmar.');
            $this->cierres->registrar($contexto, 'cierre', [
                'fecha_limite' => $estado->limite,
                'datos' => json_encode($resumen, JSON_THROW_ON_ERROR),
            ]);
            $this->cierres->avisar($contexto, 'Cierre docente confirmado', ['colegio', 'docentes']);
        });
        return back()->with('success', 'Calificaciones cerradas.');
    }

    public function general(Request $request)
    {
        DB::transaction(function () use ($request) {
            $periodo = $this->periodo($request);
            $contextos = $this->cierres->contextos()->where('periodo.id', $periodo->id)->lockForUpdate()->get();
            $this->exigir($contextos->isNotEmpty(), 'El período no tiene materias vinculadas.');
            $versiones = [];
            foreach ($contextos as $contexto) {
                $estado = $this->cierres->estado($contexto);
                $this->exigir($estado->cerrado && $estado->version, 'Faltan cierres docentes.');
                $resumen = $this->cierres->resultadosVigentes($contexto, $estado);
                $this->exigir($periodo->permitir_pendientes || $this->cierres->completo($resumen), 'Hay resultados o reglas pendientes.');
                $versiones[$contexto->materia_ciclo] = $estado->version;
            }
            ksort($versiones);
            $general = (object) ['periodo_id' => $periodo->id];
            $anterior = $this->cierres->operaciones($general)->where('accion', 'general')->latest('id')->value('datos');
            $this->exigir(json_decode($anterior, true) != $versiones, 'El cierre general ya fue confirmado.');
            $this->cierres->registrar($general, 'general', ['datos' => json_encode($versiones)]);
            DB::table('academic_periods')->where('id', $periodo->id)->update(['cerrado_at' => now()]);
            foreach ($contextos as $contexto) {
                $this->cierres->avisar($contexto, 'Cierre general confirmado', ['docentes', 'colegio']);
            }
        });
        return back()->with('success', 'Cierre general confirmado.');
    }

    public function solicitud(Request $request)
    {
        $motivo = $request->validate(['motivo' => 'required|string|max:500'])['motivo'];
        DB::transaction(function () use ($request, $motivo) {
            $contexto = $this->cierres->contexto($request);
            $estado = $this->cierres->estado($contexto);
            $this->exigir($estado->puedeSolicitar, 'La solicitud de prórroga no está habilitada.');
            $this->cierres->registrar($contexto, 'solicitud', ['motivo' => $motivo, 'fecha_limite' => $estado->limite]);
            $this->cierres->avisar($contexto, 'Solicitud de prórroga', ['colegio']);
        });
        return back()->with('success', 'Solicitud enviada.');
    }

    public function resolver(Request $request)
    {
        $datos = $request->validate([
            'solicitud_id' => 'required|integer', 'decision' => 'required|in:aprobacion,rechazo',
            'motivo' => 'required|string|max:500',
            'fecha_limite' => 'exclude_unless:decision,aprobacion|required|date_format:Y-m-d',
        ]);
        DB::transaction(function () use ($request, $datos) {
            $contexto = $this->cierres->contexto($request);
            $estado = $this->cierres->estado($contexto);
            $this->exigir(!$estado->cerrado && $contexto->politica === 'excepciones'
                && optional($estado->solicitud)->id == $datos['solicitud_id'], 'La solicitud ya no está vigente.');
            $aprobada = $datos['decision'] === 'aprobacion';
            if ($aprobada) {
                $this->exigir($datos['fecha_limite'] > $estado->limite && $datos['fecha_limite'] >= today()->toDateString(),
                    'Elegí una fecha vigente posterior al límite de carga.');
            }
            $this->cierres->registrar($contexto, $datos['decision'], [
                'motivo' => $datos['motivo'], 'solicitud_id' => $datos['solicitud_id'],
                'fecha_limite' => $aprobada ? $datos['fecha_limite'] : null,
            ]);
            $this->cierres->avisar($contexto, $aprobada ? 'Prórroga aprobada hasta '.$datos['fecha_limite'] : 'Prórroga rechazada', ['docentes']);
        });
        return back()->with('success', 'Solicitud resuelta.');
    }

    public function reapertura(Request $request)
    {
        $motivo = $request->validate(['motivo' => 'required|string|max:500'])['motivo'];
        DB::transaction(function () use ($request, $motivo) {
            $contexto = $this->cierres->contexto($request);
            $estado = $this->cierres->estado($contexto);
            $this->exigir($estado->cerrado && $estado->version, 'La materia no tiene un cierre vigente.');
            $this->cierres->registrar($contexto, 'reapertura', ['motivo' => $motivo]);
            $this->cierres->avisar($contexto, 'Reapertura de calificaciones', ['docentes', 'colegio']);
        });
        return back()->with('success', 'Materia reabierta.');
    }
}

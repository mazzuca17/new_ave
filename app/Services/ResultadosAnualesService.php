<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResultadosAnualesService
{
    private $cierres;
    private $calculo;
    private $acceso;

    public function __construct(CierresCalificacionesService $cierres, CalculoAnualService $calculo, AccesoInstitucionalService $acceso)
    {
        $this->cierres = $cierres;
        $this->calculo = $calculo;
        $this->acceso = $acceso;
    }

    public function reglas()
    {
        $ultima = $this->cierres->operaciones((object) [])->where('accion', 'configuracion_anual')->latest('id')->first();
        return $ultima ? json_decode($ultima->datos, true) + ['version' => $ultima->id] : [
            'version' => null, 'intentos' => 1, 'inicio' => null, 'limite' => null,
            'criterio' => 'mayor', 'metodo' => 'simple', 'pesos' => [], 'minima' => null,
            'exigencia' => 'promedio', 'integradora' => false, 'porcentaje' => 20,
            'decimales' => 2, 'redondeo' => 'convencional', 'conceptual' => 'manual',
        ];
    }

    private function transaccion(callable $operacion)
    {
        $institucion = $this->acceso->institucion();
        return DB::transaction(function () use ($institucion, $operacion) {
            $institucion->newQuery()->whereKey($institucion->id)->lockForUpdate()->firstOrFail();
            return $operacion();
        }, 3);
    }

    public function configurar(array $reglas)
    {
        $this->transaccion(function () use ($reglas) {
            $this->cierres->registrar((object) [], 'configuracion_anual', ['datos' => json_encode($reglas)]);
        });
    }

    public function listado()
    {
        return $this->cierres->contextos()->get()->unique('materia_ciclo')->map(function ($contexto) {
            $operacion = $this->cierres->operaciones($this->ambito($contexto))
                ->whereIn('accion', ['cierre_anual', 'reapertura_anual'])->latest('id')->value('accion');
            $contexto->estado = ['cierre_anual' => 'Cerrado', 'reapertura_anual' => 'Reabierto'][$operacion] ?? 'Abierto';
            return $contexto;
        });
    }

    private function ambito($contexto)
    {
        return (object) ['ciclo_id' => $contexto->ciclo_id, 'materia_ciclo' => $contexto->materia_ciclo];
    }

    public function consultar(int $materia, bool $bloquear = false)
    {
        $consulta = $this->cierres->contextos()->where('vinculacion.id', $materia);
        $contextos = ($bloquear ? $consulta->lockForUpdate() : $consulta)->get();
        $contexto = $contextos->first();
        abort_unless($contexto, 403);
        $ambito = $this->ambito($contexto);
        $historial = $this->cierres->operaciones($ambito)->orderBy('id')->get()->each(function ($fila) {
            $fila->datos = json_decode($fila->datos, true);
        });
        $ultimo = $historial->whereIn('accion', ['cierre_anual', 'reapertura_anual'])->last();
        $cerrado = optional($ultimo)->accion === 'cierre_anual';
        $resumen = $cerrado ? $ultimo->datos : $this->calcular($contextos, $historial);
        $huella = hash('sha256', json_encode([$ambito, $resumen, optional($historial->last())->id]));
        return compact('contexto', 'ambito', 'historial', 'cerrado', 'resumen', 'huella');
    }

    private function calcular($contextos, $historial)
    {
        $reglas = $this->reglas();
        $versiones = [];
        $periodos = [];
        $escala = null;
        $errores = [];
        foreach ($contextos as $contexto) {
            $estado = $this->cierres->estado($contexto);
            $id = $contexto->periodo_id;
            $versiones[$id] = $estado->version;
            if (!$estado->version) {
                $errores[] = 'Falta cerrar '.$contexto->periodo;
                continue;
            }
            $cierre = $this->cierres->resultadosVigentes($contexto, $estado);
            $evaluaciones = $this->cierres->evaluaciones($contexto)->get();
            $actual = $cierre['escala'] ?? optional($evaluaciones->first())->escala;
            if (!$actual || array_filter(ResultadosAcademicosService::faltantes($actual))) {
                $errores[] = 'Revisá las reglas de '.$contexto->periodo;
                continue;
            }
            $escala = $escala ?? $actual;
            if ($actual['conceptos'] !== $escala['conceptos'] || $actual['minimo'] != $escala['minimo']
                || $actual['maximo'] != $escala['maximo']) {
                $errores[] = 'Escalas incompatibles en '.$contexto->periodo;
            }
            $periodos[$id] = [
                'nombre' => $contexto->periodo, 'escala' => $actual, 'version' => $estado->version,
                'evaluaciones' => $evaluaciones, 'filas' => collect($cierre['filas'])->keyBy('id'),
            ];
        }
        if ($escala && !$escala['conceptos'] && $reglas['minima'] === null && collect($periodos)->pluck('escala.aprobacion')->unique()->count() > 1) {
            $errores[] = 'Definí una mínima anual para los distintos umbrales de aprobación';
        }
        if ($escala && !$escala['conceptos'] && $reglas['minima'] !== null) {
            if ($reglas['minima'] < $escala['minimo'] || $reglas['minima'] > $escala['maximo']) {
                $errores[] = 'La mínima anual está fuera de la escala';
            }
            $escala['aprobacion'] = $reglas['minima'];
        }
        $filas = [];
        $eventos = $historial->whereIn('accion', ['recuperatorio', 'determinacion_anual'])->groupBy('datos.alumno');
        foreach ($this->cierres->alumnos($contextos->first())->get() as $alumno) {
            $personales = $eventos->get($alumno->id, collect());
            $filas[$alumno->id] = $this->fila($alumno, $periodos, $escala, $reglas, $personales, $errores);
        }
        return compact('versiones', 'reglas', 'escala', 'filas', 'errores');
    }

    private function objetivo($nombre, $original, $escala, $version, $eventos, $clave)
    {
        $intentos = $eventos->where('accion', 'recuperatorio')->where('datos.clave', $clave)
            ->where('datos.version', $version)->pluck('datos')->keyBy('intento');
        $ultimo = $intentos->last();
        $pendiente = $ultimo && $ultimo['valor'] === null;
        $valor = $ultimo['resultante'] ?? $original;
        $cantidad = $intentos->count();
        $aprueba = $valor !== null && $this->calculo->aprueba($valor, $escala);
        $recuperatorio = $ultimo['valor'] ?? null;
        return compact('nombre', 'original', 'recuperatorio', 'escala', 'version', 'valor', 'cantidad', 'pendiente', 'aprueba');
    }

    private function fila($alumno, $periodos, $escala, $reglas, $eventos, $errores)
    {
        $objetivos = $resultados = [];
        $nombre = $alumno->nombre;
        $situacion = 'pendiente';
        $valor = $justificacion = null;
        $mensaje = implode(' · ', $errores);
        foreach ($periodos as $id => $periodo) {
            $base = $periodo['filas']->get($alumno->id)['resultado'] ?? null;
            if (!$base) {
                $mensaje = 'Falta el alumno en '.$periodo['nombre'];
                continue;
            }
            $escalaPeriodo = $periodo['escala'];
            $version = $periodo['version'];
            $pruebas = [];
            $cambio = false;
            foreach ($base['detalle'] as $indice => $detalle) {
                $evaluacion = $detalle['evaluacion'] ?? optional($periodo['evaluaciones']->get($indice))->id;
                if (!$evaluacion) {
                    $mensaje = 'Falta identificar una evaluación de '.$periodo['nombre'];
                    continue;
                }
                $clave = 'e'.$evaluacion;
                $original = $detalle['original'] ?? $detalle['valor'];
                if ($escalaPeriodo['conceptos'] && !array_key_exists('original', $detalle)) {
                    $original = collect($escalaPeriodo['conceptos'])->firstWhere('label', $original)['valor'] ?? null;
                }
                $prueba = $this->objetivo($periodo['nombre'].' · '.$detalle['nombre'], $original, $escalaPeriodo, $version, $eventos, $clave);
                $objetivos[$clave] = $prueba + ['periodo' => 'p'.$id];
                $pruebas[$evaluacion] = $prueba + ['criterio' => $detalle['criterio']];
                $cambio = $cambio || $prueba['valor'] !== $original;
            }
            $original = $base['concepto']['valor'] ?? (($base['completo'] ?? false) ? $base['promedio'] : null);
            if ($cambio) {
                $original = $escalaPeriodo['conceptos'] ? null : $this->calculo->recalcular($pruebas, $escalaPeriodo);
            }
            $clave = 'p'.$id;
            $resultados[] = $objetivos[$clave] = $this->objetivo($periodo['nombre'], $original, $escalaPeriodo, $version, $eventos, $clave);
        }
        $determinacion = $eventos->where('accion', 'determinacion_anual')->last()->datos ?? [];
        $integradora = $concepto = null;
        if ($escala && !$errores) {
            $intento = $eventos->where('datos.clave', 'integradora')->last();
            $firma = hash('sha256', json_encode([$reglas, $objetivos, optional($intento)->id]));
            if ($reglas['integradora']) {
                $original = $determinacion['integradora'] ?? null;
                $objetivos['integradora'] = $this->objetivo('Integradora final', $original, $escala, $determinacion['origen'] ?? 0, $eventos, 'integradora');
                $integradora = $objetivos['integradora']['valor'];
            }
            if (($determinacion['firma'] ?? null) === $firma) {
                $concepto = $determinacion['concepto'] ?? null;
                $justificacion = $determinacion['justificacion'] ?? null;
            }
        }
        if ($escala && $escala['conceptos'] && $reglas['conceptual'] === 'periodos' && !$mensaje) {
            $aprueba = !collect($resultados)->contains('aprueba', false)
                && (!$reglas['integradora'] || $this->calculo->aprueba($integradora, $escala));
            $conceptos = collect($escala['conceptos'])->where('aprueba', $aprueba);
            $concepto = $conceptos->count() === 1 ? $conceptos->first()['valor'] : null;
        }
        if (collect($objetivos)->contains('pendiente', true)) {
            $situacion = 'en_recuperacion';
            $mensaje = 'Hay recuperatorios pendientes';
        } elseif (!$mensaje && $justificacion) {
            $situacion = 'no_evaluable';
        } elseif (!$mensaje) {
            $anual = $this->calculo->anual($resultados, $reglas, $escala, $integradora, $concepto);
            $valor = $anual['valor'];
            $situacion = $anual['situacion'];
            $mensaje = $anual['mensaje'];
        }
        return compact('nombre', 'situacion', 'valor', 'mensaje', 'justificacion', 'objetivos', 'integradora', 'concepto')
            + ['firma' => $firma ?? null];
    }

    public function operar(int $materia, string $accion, array $datos)
    {
        $this->transaccion(function () use ($materia, $accion, $datos) {
            $consulta = $this->consultar($materia, true);
            ['ambito' => $ambito, 'resumen' => $resumen, 'cerrado' => $cerrado, 'huella' => $huella] = $consulta;
            abort_unless(hash_equals($huella, $datos['huella']), 409, 'Los resultados cambiaron. Volvé a consultar.');
            $this->exigir($cerrado === ($accion === 'reapertura_anual'), 'El estado del cierre anual cambió.');
            if ($accion === 'reapertura_anual') {
                $this->registrar($ambito, $accion, ['cierre' => $consulta['historial']->last()->id], $datos['motivo']);
                return;
            }
            $this->exigir(!$resumen['errores'] && $resumen['filas'], 'Revisá los períodos y las reglas anuales.');
            if ($accion === 'cierre_anual') {
                foreach ($resumen['filas'] as $fila) {
                    $this->exigir(in_array($fila['situacion'], ['aprobado', 'no_aprobado', 'no_evaluable']), 'Hay resultados sin resolver.');
                }
                $this->registrar($ambito, $accion, $resumen);
                return;
            }
            $cantidad = 0;
            foreach ($datos['filas'] as $alumno => $entrada) {
                abort_unless(isset($resumen['filas'][$alumno]), 403);
                if (!array_filter($entrada, fn ($valor) => $valor !== null && $valor !== '')) {
                    continue;
                }
                $fila = $resumen['filas'][$alumno];
                $registro = $accion === 'recuperatorio'
                    ? $this->recuperar($fila, $entrada, $resumen['reglas'])
                    : $this->determinar($fila, $entrada, $resumen);
                $this->registrar($ambito, $accion, ['alumno' => $alumno, 'nombre' => $fila['nombre']] + $registro);
                $cantidad++;
            }
            $this->exigir($cantidad, 'Ingresá al menos un resultado.');
        });
    }

    private function registrar($ambito, $accion, array $datos, $motivo = null)
    {
        $this->cierres->registrar($ambito, $accion, [
            'ciclo_id' => $ambito->ciclo_id, 'datos' => json_encode($datos, JSON_THROW_ON_ERROR), 'motivo' => $motivo,
        ]);
    }

    private function exigir($condicion, $mensaje)
    {
        if (!$condicion) {
            throw ValidationException::withMessages(['anual' => $mensaje]);
        }
    }

    private function recuperar($fila, $entrada, $reglas)
    {
        $clave = $entrada['clave'];
        $objetivo = $fila['objetivos'][$clave] ?? null;
        $this->exigir($objetivo && ($clave !== 'integradora' || $objetivo['original'] !== null), 'Seleccioná una evaluación o un período válido.');
        if (isset($objetivo['periodo'])) {
            $this->exigir(!$fila['objetivos'][$objetivo['periodo']]['cantidad'], 'El período ya tiene recuperatorios registrados.');
        }
        $this->exigir(!collect($fila['objetivos'])->where('periodo', $clave)->contains('pendiente', true), 'Resolvé primero los intentos de las evaluaciones.');
        $fecha = $entrada['fecha'];
        $this->exigir((!$reglas['inicio'] || $fecha >= $reglas['inicio']) && (!$reglas['limite'] || $fecha <= $reglas['limite'])
            && (!$reglas['limite'] || today()->toDateString() <= $reglas['limite']), 'El recuperatorio está fuera de plazo.');
        $valor = $entrada['valor'] ?? null;
        $pendiente = !empty($entrada['pendiente']);
        $this->exigir($pendiente === ($valor === null) && (!$pendiente || !$objetivo['pendiente']), 'Indicá una nota o marcá el intento pendiente.');
        $intento = $objetivo['cantidad'] + ($objetivo['pendiente'] ? 0 : 1);
        $this->exigir($intento <= $reglas['intentos'], 'Se alcanzó el máximo de intentos.');
        $escala = $objetivo['escala'];
        $criterio = $reglas['criterio'];
        $this->exigir(!$escala['conceptos'] || in_array($criterio, ['mayor', 'ultima']), 'Elegí un criterio compatible con conceptos.');
        $anterior = $objetivo['valor'];
        $resultante = $anterior;
        if (!$pendiente) {
            $valor = $this->calculo->validar($valor, $escala);
            $resultante = $this->calculo->recuperar($anterior, $valor, $escala, $criterio);
        }
        $observaciones = $entrada['observaciones'] ?? null;
        $version = $objetivo['version'];
        $original = $objetivo['original'];
        $destino = $objetivo['nombre'];
        return compact('clave', 'intento', 'version', 'original', 'anterior', 'valor', 'resultante', 'criterio', 'fecha', 'observaciones', 'destino');
    }

    private function determinar($fila, $entrada, $resumen)
    {
        $this->exigir($fila['situacion'] !== 'en_recuperacion', 'Resolvé los recuperatorios pendientes.');
        $escala = $resumen['escala'];
        $reglas = $resumen['reglas'];
        $justificacion = $entrada['justificacion'] ?? null;
        $concepto = $entrada['concepto'] ?? null;
        $integradora = $entrada['integradora'] ?? null;
        $this->exigir(!$justificacion || ($concepto === null && $integradora === null), 'Ingresá solo la justificación si el alumno no es evaluable.');
        $this->exigir($concepto === null || ($escala['conceptos'] && $reglas['conceptual'] === 'manual'), 'La escala no admite una determinación manual.');
        $this->exigir($integradora === null || $reglas['integradora'], 'La integradora está deshabilitada.');
        if ($concepto !== null) {
            $concepto = $this->calculo->validar($concepto, $escala);
        }
        if ($integradora !== null) {
            $integradora = $this->calculo->validar($integradora, $escala);
        }
        $firma = $fila['firma'];
        $origen = $fila['objetivos']['integradora']['version'] ?? 0;
        $original = $fila['objetivos']['integradora']['original'] ?? null;
        $this->exigir($original === null || $integradora === null || $integradora === $original, 'Usá un recuperatorio para modificar la integradora.');
        $integradora = $integradora ?? $original;
        return compact('firma', 'concepto', 'integradora', 'origen', 'justificacion');
    }
}

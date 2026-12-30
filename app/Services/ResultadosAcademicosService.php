<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ResultadosAcademicosService
{
    public static function faltantes(array $escala): array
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

    public function calcular(Collection $alumnos, Collection $evaluaciones, Collection $notas): array
    {
        if ($evaluaciones->isEmpty()) {
            return [];
        }

        $primera = $evaluaciones->first();
        $escala = $primera->escala;
        $conceptos = collect($escala['conceptos'])->keyBy('valor');
        $manuales = $conceptos->isEmpty() ? collect() : DB::table('resultados_conceptuales')
            ->where('evaluacion_id', $primera->id)->whereIn('student_id', $alumnos)->get()->keyBy('student_id');

        $resultados = [];
        foreach ($alumnos as $alumno) {
            $detalle = [];
            $grupos = [];
            $versiones = [];
            $estados = [];
            foreach ($evaluaciones as $evaluacion) {
                $nota = $notas->get($alumno.'-'.$evaluacion->id);
                $versiones[$evaluacion->id] = $nota->version ?? 0;
                $valor = $nota->concepto ?? $nota->grade_value ?? null;
                $estado = $nota->estado ?? ($valor !== null ? 'calificada' : 'pendiente');
                $estados[] = $estado;
                $detalle[] = [
                    'evaluacion' => $evaluacion->id,
                    'original' => $valor,
                    'nombre' => $evaluacion->nombre,
                    'criterio' => $evaluacion->criterio,
                    'valor' => $conceptos->get($valor)['label'] ?? $valor,
                    'estado' => $estado,
                    'observaciones' => $nota->observations ?? '',
                    'justificacion' => $estado === 'no_evaluable' ? $nota->observations : null,
                ];
                if ($estado === 'calificada') {
                    $grupos[$evaluacion->criterio][] = $valor;
                }
            }

            $completo = !array_diff($estados, ['calificada']);
            $situacion = 'pendiente';
            if (count(array_unique($estados)) === 1 && in_array($estados[0], ['ausente', 'no_evaluable'], true)) {
                $situacion = $estados[0];
            }
            $promedio = null;
            $criterios = [];
            $revision = null;
            $concepto = null;
            $aprueba = null;
            if ($conceptos->isNotEmpty()) {
                $revision = hash('sha256', json_encode($versiones));
                $manual = $manuales->get($alumno);
                if ($completo && $manual && $manual->revision === $revision) {
                    $concepto = $conceptos->get($manual->concepto);
                    $aprueba = $concepto['aprueba'] ?? null;
                }
            } else {
                $total = null;
                if (!$escala['criterios']) {
                    if ($grupos) {
                        $total = array_sum($grupos['']) / count($grupos['']);
                    }
                } elseif (!empty($escala['ponderaciones'])) {
                    $total = 0;
                    foreach ($escala['ponderaciones'] as $peso) {
                        $valores = $grupos[$peso['nombre']] ?? [];
                        $media = $valores ? array_sum($valores) / count($valores) : null;
                        $aporte = $media === null ? null : $media * $peso['porcentaje'] / 100;
                        $criterios[] = $peso + ['promedio' => $media, 'aporte' => $aporte];
                        if ($media === null) {
                            $completo = false;
                            $total = null;
                        } elseif ($total !== null) {
                            $total += $aporte;
                        }
                    }
                } else {
                    $completo = false;
                }
                if ($total !== null && isset($escala['decimales'], $escala['redondeo'])) {
                    $promedio = $this->redondear($total, $escala);
                    if ($completo && isset($escala['aprobacion'])) {
                        $aprueba = $promedio >= $escala['aprobacion'];
                    }
                }
            }
            if ($aprueba !== null) {
                $situacion = $aprueba ? 'aprobado' : 'no_aprobado';
            }
            $resultados[$alumno] = compact('promedio', 'situacion', 'completo', 'criterios', 'detalle', 'revision', 'concepto');
        }
        return $resultados;
    }

    public function redondear(float $total, array $escala): string
    {
        $decimales = $escala['decimales'];
        $factor = 10 ** $decimales;
        $valor = round($total * $factor, 9);
        switch ($escala['redondeo']) {
            case 'arriba':
                $valor = ceil($valor);
                break;
            case 'abajo':
                $valor = floor($valor);
                break;
            case 'truncar':
                $valor = (int) $valor;
                break;
            default:
                $valor = round($valor, 0, PHP_ROUND_HALF_UP);
        }
        return number_format($valor / $factor, $decimales, '.', '');
    }
}

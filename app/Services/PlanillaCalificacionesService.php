<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlanillaCalificacionesService
{
    private const ESTADOS = [
        'pendiente' => 'Pendiente', 'ausente' => 'Ausente', 'no_evaluable' => 'No evaluable',
        'aprobado' => 'Aprobado', 'no_aprobado' => 'No aprobado', 'en_recuperacion' => 'En recuperación',
    ];

    private $cierres;

    public function __construct(CierresCalificacionesService $cierres)
    {
        $this->cierres = $cierres;
    }

    public function exportar(Request $request)
    {
        $datos = $request->validate(['formato' => 'required|in:xlsx,csv', 'plantilla' => 'sometimes|boolean']);
        $filas = DB::transaction(function () use ($request) {
            $contexto = $this->cierres->contexto($request);
            if ($request->boolean('plantilla')) {
                $this->cierres->verificarCarga($contexto);
            }
            return $this->planilla($contexto, $request->boolean('plantilla'));
        });
        return ArchivoCalificaciones::descargar(PresentacionCalificaciones::preparar(
            $filas, $request->boolean('plantilla'), $datos['formato'] === 'xlsx'
        ), $datos['formato']);
    }

    public function anual(Request $request, ResultadosAnualesService $anuales)
    {
        $datos = $request->validate(['formato' => 'required|in:xlsx,csv', 'materia_ciclo' => 'required|integer']);
        $detalle = $anuales->consultar($datos['materia_ciclo']);
        $contexto = $detalle['contexto'];
        $filas = [
            [$contexto->ciclo, $contexto->curso, $contexto->materia, $detalle['cerrado'] ? 'Cerrado' : 'Provisional'],
            ['ID alumno', 'Alumno', 'Resultado anual', 'Situación'],
        ];
        foreach ($detalle['resumen']['filas'] as $id => $fila) {
            $valor = $fila['valor'];
            if ($valor !== null && empty($detalle['resumen']['escala']['conceptos'])) {
                $valor = number_format($valor, $detalle['resumen']['reglas']['decimales'] ?? $detalle['resumen']['escala']['decimales'] ?? 2, ',', '');
            }
            $filas[] = [$id, $fila['nombre'], $valor, self::ESTADOS[$fila['situacion']]];
        }
        $resumen = $detalle['resumen'];
        $institucion = app(AccesoInstitucionalService::class)->institucion()->name;
        $decimales = empty($resumen['escala']['conceptos']) ? ($resumen['reglas']['decimales'] ?? $resumen['escala']['decimales'] ?? 2) : null;
        return ArchivoCalificaciones::descargar(PresentacionCalificaciones::preparar(
            compact('filas', 'institucion', 'decimales'), false, $datos['formato'] === 'xlsx'
        ), $datos['formato']);
    }

    public function planilla($contexto, bool $plantilla = false): array
    {
        $planilla = $this->cierres->planilla($contexto);
        $estado = $this->cierres->estado($contexto);
        $resumen = $estado->version ? $this->cierres->resultadosVigentes($contexto, $estado)
            : $this->cierres->resumen($contexto, $planilla);
        $revision = hash('sha256', json_encode([$resumen['huella'], $this->cierres->operaciones($contexto)->max('id')]));
        $filas = [
            [(string) $contexto->ciclo, (string) $contexto->curso, (string) $contexto->materia, (string) $contexto->periodo,
                $estado->cerrado ? 'Cerrado' : 'Provisional', $revision],
            ['ID alumno', 'Alumno'],
        ];
        $evaluaciones = $planilla['evaluaciones']->keyBy('id');
        $detalle = $resumen['filas'][0]['resultado']['detalle'] ?? [];
        foreach ($detalle ?: $evaluaciones as $item) {
            $filas[1][] = $item['nombre'].' · '.$item['criterio'].' ('.($item['evaluacion'] ?? $item['id']).')';
            $filas[1][] = 'Estado';
            $filas[1][] = 'Observaciones';
        }
        if (!$plantilla) {
            array_push($filas[1], 'Promedio', 'Concepto final', 'Situación');
        }
        $justificaciones = [];
        foreach ($resumen['filas'] as $alumno) {
            $fila = [(string) $alumno['id'], $alumno['nombre']];
            $resultado = $alumno['resultado'];
            foreach ($resultado['detalle'] as $item) {
                $nota = $planilla['notas']->get($alumno['id'].'-'.$item['evaluacion']);
                $valor = $item['original'];
                if ($valor !== null && empty($resumen['escala']['conceptos'])) {
                    $decimales = max($resumen['escala']['decimales'] ?? 2, strlen(explode('.', rtrim((string) $valor, '0'))[1] ?? ''));
                    $valor = number_format($valor, $decimales, ',', '');
                }
                $situacion = ($nota || $estado->cerrado) && $item['estado'] !== 'calificada' ? self::ESTADOS[$item['estado']] : '';
                $justificaciones[count($filas) - 2][count($fila)] = $plantilla ? '' : $item['justificacion'] ?? '';
                array_push($fila, $plantilla ? '' : $valor, $plantilla ? '' : $situacion,
                    $plantilla ? '' : ($item['observaciones'] ?? ''));
            }
            if (!$plantilla) {
                array_push($fila, $resultado['promedio'] ?? '', $resultado['concepto']['label'] ?? '', self::ESTADOS[$resultado['situacion']]);
            }
            $filas[] = $fila;
        }
        $institucion = app(AccesoInstitucionalService::class)->institucion()->name;
        $decimales = empty($resumen['escala']['conceptos']) ? ($resumen['escala']['decimales'] ?? 2) : null;
        return compact('filas', 'evaluaciones', 'revision', 'planilla', 'institucion', 'decimales', 'justificaciones');
    }

    public function revisar(array $entrada, array $actual): array
    {
        if (($entrada[1][0] ?? '') !== 'ID alumno') {
            $entrada = PresentacionCalificaciones::importar($entrada, $actual);
        }
        $filas = $actual['filas'];
        $cabecera = $entrada[0] ?? [];
        abort_unless(count($cabecera) >= 6 && isset($entrada[1]), 422, 'El archivo no tiene el formato de la planilla de AVE.');
        abort_unless(($cabecera[5] ?? '') === $actual['revision'], 409,
            'La planilla está desactualizada o corresponde a otro curso, materia o período. Descargá una nueva.');
        $columnas = count($filas[1]) - 3;
        $encabezado = $entrada[1] ?? [];
        $plantilla = $encabezado === array_slice($filas[1], 0, $columnas);
        abort_unless(array_slice($cabecera, 0, 6) === $filas[0] && ($plantilla || $encabezado === $filas[1]), 422,
            'Revisá los encabezados y el orden de las evaluaciones.');
        abort_unless($actual['evaluaciones']->isNotEmpty() && count($entrada) > 2, 422, 'La planilla debe incluir alumnos y evaluaciones.');
        abort_if(count($entrada) * $actual['evaluaciones']->count() > 20000, 422, 'La planilla supera las 20.000 calificaciones.');
        $alumnos = collect(array_slice($filas, 2))->keyBy(0);
        $vistos = $celdas = [];
        foreach ($entrada as $indice => $fila) {
            if ($indice < 2 || !array_filter($fila, fn ($valor) => $valor !== null && $valor !== '')) {
                continue;
            }
            $alumno = $fila[0] ?? '';
            $original = $alumnos->get($alumno);
            $numero = $indice + 1;
            $error = null;
            if (!$original || ($fila[1] ?? '') !== $original[1]) {
                $error = 'El identificador y el nombre no coinciden con la matrícula.';
            } elseif (isset($vistos[$alumno])) {
                $error = 'Alumno repetido.';
            } elseif (array_diff_key(array_filter($fila, fn ($valor) => $valor !== null && $valor !== ''), array_slice($original, 0, $plantilla ? $columnas : count($original)))) {
                $error = 'Hay columnas adicionales.';
            }
            if ($error) {
                $celdas[] = ['fila' => $numero, 'columna' => 'Alumno', 'error' => $error];
                continue;
            }
            $vistos[$alumno] = true;
            $columna = 2;
            foreach ($actual['evaluaciones'] as $evaluacion) {
                $nombre = $filas[1][$columna];
                $valor = trim($fila[$columna] ?? '');
                $estado = trim($fila[$columna + 1] ?? '');
                $observaciones = $fila[$columna + 2] ?? '';
                $anterior = array_slice($original, $columna, 3);
                $columna += 3;
                $nota = $actual['planilla']['notas']->get($alumno.'-'.$evaluacion->id);
                $datos = [
                    'alumno' => $alumno, 'evaluacion' => $evaluacion->id, 'version' => $nota->version ?? 0,
                    'observaciones' => $observaciones === '' ? ($nota->observations ?? '') : $observaciones,
                ];
                $error = null;
                $campo = $nombre;
                if ($valor !== '') {
                    $datos['valor'] = $valor;
                    if (preg_match('/^[=+@]|^-(?!\d)/', $valor)) {
                        $error = 'El valor comienza con un signo de fórmula.';
                    }
                }
                if ($estado !== '') {
                    $datos['estado'] = array_search($estado, self::ESTADOS, true) ?: 'inválido';
                }
                if ($valor === '' && $estado === '' && $nota) {
                    if ($nota->estado) {
                        $datos['estado'] = $nota->estado;
                    } else {
                        $datos['valor'] = (string) ($nota->concepto ?? $nota->grade_value);
                    }
                }
                if ($observaciones !== ($nota->observations ?? '') && preg_match('/^[\s\x00-\x20]*[=+@-]/u', $observaciones)) {
                    $campo .= ' · Observaciones';
                    $error = 'La observación comienza con un signo de fórmula.';
                }
                $celdas[] = [
                    'fila' => $numero, 'columna' => $campo, 'alumno' => $original[1], 'anterior' => $anterior,
                    'datos' => $datos, 'estadoArchivo' => $estado, 'error' => $error,
                    'vacia' => $valor === '' && $estado === '' && $observaciones === '',
                ];
            }
        }
        abort_unless($celdas, 422, 'El archivo no contiene calificaciones para revisar.');
        return $celdas;
    }
}

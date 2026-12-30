<?php

namespace App\Services;

class PresentacionCalificaciones
{
    private static function nombres(array $filas): array
    {
        $nombres = [];
        $usados = [];
        foreach ($filas as $indice => $fila) {
            $nombre = $fila[1];
            $nombres[$indice] = $nombre;
            for ($n = 2; isset($usados[$nombres[$indice]]); $n++) {
                $nombres[$indice] = $nombre.' ('.$n.')';
            }
            $usados[$nombres[$indice]] = true;
        }
        return $nombres;
    }

    private static function referencia($revision, $id): string
    {
        return 'AV'.substr(hash_hmac('sha256', $revision.':'.$id, config('app.key')), 0, 20);
    }

    private static function encabezado(array $columnas): array
    {
        $cabecera = ['Referencia', 'Alumno'];
        foreach (array_slice($columnas, 2) as $indice => $nombre) {
            if ($indice % 3 === 0) {
                $evaluacion = preg_replace('/ \(\d+\)$/', '', $nombre);
                $titulo = $evaluacion;
                for ($n = 2; in_array($titulo, $cabecera, true); $n++) {
                    $titulo = $evaluacion.' ('.$n.')';
                }
                array_push($cabecera, $titulo, 'Estado · '.$titulo, 'Observaciones · '.$titulo);
            }
        }
        return $cabecera;
    }

    public static function preparar(array $datos, bool $editable, bool $excel): array
    {
        $filas = $datos['filas'];
        $contexto = array_shift($filas);
        $columnas = array_shift($filas);
        $anual = count($contexto) === 4;
        $titulo = $anual ? 'Resultados anuales' : ($editable ? 'Plantilla de calificaciones' : 'Calificaciones');
        $titulo .= ' · '.($editable ? 'Carga de notas' : ($anual ? $contexto[3] : $contexto[4]));
        $subtitulo = implode(' · ', array_merge([$datos['institucion']], array_slice($contexto, 0, $anual ? 3 : 4)));
        $finales = $anual ? array_slice($columnas, 2) : ($editable ? [] : array_splice($columnas, -3));
        $cabecera = self::encabezado($anual ? array_slice($columnas, 0, 2) : $columnas);
        $principal = ['Alumno'];
        $numericas = [];
        for ($i = 2; $i < count($cabecera); $i += 3) {
            $numericas[] = count($principal);
            $principal[] = $cabecera[$i];
            if (!$excel) {
                array_push($principal, $cabecera[$i + 1], $cabecera[$i + 2]);
            }
        }
        if (!$editable) {
            $numericas[] = count($principal);
        }
        $principal = array_merge($principal, $finales);
        $tabla = [$editable && !$excel ? $cabecera : $principal];
        $detalle = [['Alumno', 'Evaluación', 'Estado', 'Justificación', 'Observaciones']];
        $meta = [$contexto, $columnas];
        $nombres = self::nombres($filas);
        foreach ($filas as $indice => $fila) {
            $nombre = $nombres[$indice];
            $registro = [$nombre];
            if ($editable) {
                $referencia = self::referencia($contexto[5], $fila[0]);
                $versiones = [];
                foreach ($datos['evaluaciones'] as $evaluacion) {
                    $nota = $datos['planilla']['notas']->get($fila[0].'-'.$evaluacion->id);
                    $versiones[] = $nota->version ?? 0;
                }
                $meta[] = array_merge([$fila[0], $nombre, $referencia], $versiones);
                if (!$excel) {
                    array_unshift($registro, $referencia);
                }
            }
            for ($i = 2; $i < count($cabecera); $i += 3) {
                $registro[] = $fila[$i];
                $justificacion = $datos['justificaciones'][$indice][$i] ?? '';
                if (!$excel) {
                    $registro[] = $fila[$i + 1];
                    $registro[] = trim($justificacion.' '.$fila[$i + 2]);
                } elseif ($editable || $fila[$i + 1] || $justificacion !== '' || $fila[$i + 2] !== '') {
                    $detalle[] = [$nombre, $cabecera[$i], $fila[$i + 1], $justificacion, $fila[$i + 2]];
                }
            }
            foreach (array_slice($fila, count($cabecera)) as $valor) {
                $registro[] = !$excel && is_numeric($valor) && isset($datos['decimales'])
                    ? number_format($valor, $datos['decimales'], ',', '') : $valor;
            }
            $tabla[] = $registro;
        }
        if (!$excel) {
            if (!$editable) {
                $tabla[0][0] .= ' · '.($anual ? $contexto[3] : $contexto[4]);
                $columnas = [0 => true];
                foreach (array_slice($tabla, 1) as $registro) {
                    foreach ($registro as $i => $valor) {
                        if ($valor !== '' && $valor !== null) {
                            $columnas[$i] = true;
                        }
                    }
                }
                foreach ($tabla as &$registro) {
                    $registro = array_values(array_intersect_key($registro, $columnas));
                }
                unset($registro);
            }
            return $tabla;
        }
        $decimales = $datos['decimales'];
        $hojas = ['Calificaciones' => compact('titulo', 'subtitulo', 'tabla', 'numericas', 'decimales')];
        if (count($detalle) > 1) {
            $hojas['Detalle'] = ['titulo' => 'Detalle · '.$titulo, 'subtitulo' => $subtitulo, 'tabla' => $detalle];
        }
        if ($editable) {
            $hojas['Metadatos'] = ['tabla' => $meta];
        }
        return $hojas;
    }

    public static function importar(array $entrada, array $actual): array
    {
        $filas = $actual['filas'];
        $columnas = array_slice($filas[1], 0, -3);
        $cabecera = self::encabezado($columnas);
        $nombres = self::nombres(array_slice($filas, 2));
        $referencias = [];
        foreach ($nombres as $indice => $nombre) {
            $alumno = $filas[$indice + 2];
            $referencias[self::referencia($actual['revision'], $alumno[0])] = [$alumno[0], $alumno[1], $nombre];
        }
        if (isset($entrada['hojas'])) {
            [$tabla, $detalle, $meta] = $entrada['hojas'];
            abort_unless(($meta[0][5] ?? '') === $actual['revision'], 409, 'La plantilla está desactualizada.');
            abort_unless(($meta[0] ?? []) === $filas[0] && ($meta[1] ?? []) === $columnas, 422, 'Los metadatos no coinciden.');
            $principal = ['Alumno'];
            $indices = [];
            for ($i = 2; $i < count($cabecera); $i += 3) {
                $principal[] = $cabecera[$i];
                $indices[$cabecera[$i]] = $i;
            }
            abort_unless(($tabla[2] ?? []) === $principal && ($detalle[2] ?? []) === ['Alumno', 'Evaluación', 'Estado', 'Justificación', 'Observaciones'], 422, 'Revisá los encabezados.');
            $porNombre = [];
            foreach (array_slice($meta, 2) as $fila) {
                $ref = $fila[2] ?? '';
                abort_unless(isset($referencias[$ref]) && $referencias[$ref][0] == $fila[0] && $referencias[$ref][2] === $fila[1], 422, 'Revisá los metadatos de alumnos.');
                $porNombre[$fila[1]] = $ref;
            }
            $entrada = [$cabecera];
            $posiciones = $vistos = [];
            foreach (array_slice($tabla, 3) as $fila) {
                $nombre = $fila[0] ?? '';
                abort_unless(isset($porNombre[$nombre]) && count($fila) <= count($principal), 422, 'Revisá los alumnos y las columnas.');
                $registro = [$porNombre[$nombre], $nombre];
                foreach ($indices as $i) {
                    array_push($registro, $fila[1 + intdiv($i - 2, 3)] ?? '', '', '');
                }
                $posiciones[$nombre] = count($entrada);
                $entrada[] = $registro;
            }
            foreach (array_slice($detalle, 3) as $fila) {
                [$nombre, $evaluacion] = $fila + ['', ''];
                abort_unless(isset($posiciones[$nombre], $indices[$evaluacion]) && !isset($vistos[$nombre][$evaluacion]) && count($fila) <= 5 && ($fila[3] ?? '') === '', 422, 'Revisá la hoja Detalle. Las justificaciones se gestionan en AVE.');
                $vistos[$nombre][$evaluacion] = true;
                $posicion = $posiciones[$nombre];
                $i = $indices[$evaluacion];
                $entrada[$posicion][$i + 1] = $fila[2] ?? '';
                $entrada[$posicion][$i + 2] = $fila[4] ?? '';
            }
        }
        abort_unless(($entrada[0] ?? []) === $cabecera, 422, 'Usá la plantilla editable y conservá los encabezados.');
        $resultado = [$filas[0], $columnas];
        foreach (array_slice($entrada, 1) as $fila) {
            $ref = $fila[0] ?? '';
            abort_unless(isset($referencias[$ref]), 409, 'La referencia es inválida o la plantilla está desactualizada.');
            [$id, $nombre, $visible] = $referencias[$ref];
            abort_unless(($fila[1] ?? '') === $visible, 422, 'El alumno no coincide con su referencia.');
            $resultado[] = array_merge([$id, $nombre], array_slice($fila, 2));
        }
        return $resultado;
    }
}

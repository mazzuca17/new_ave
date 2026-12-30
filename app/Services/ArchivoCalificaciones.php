<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Validation\ValidationException;

class ArchivoCalificaciones
{
    private const LIMITE = 16777216;

    private static function verificar($valido)
    {
        if (!$valido) {
            throw ValidationException::withMessages(['archivo' => 'Archivo inválido, demasiado grande o con contenido no admitido.']);
        }
    }

    public static function descargar(array $filas, string $formato)
    {
        $excel = $formato === 'xlsx';
        $tipo = $excel ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8';
        return response()->streamDownload(function () use ($filas, $excel) {
            if ($excel) {
                echo self::excel($filas);
                return;
            }
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            foreach ($filas as $fila) {
                fputcsv($salida, array_map(function ($valor) {
                    return preg_match("/^[\s\x00-\x20]*[=+@'-]/u", $valor ?? '') ? "'".$valor : $valor;
                }, $fila), ';', '"', '');
            }
        }, 'calificaciones.'.$formato, ['Content-Type' => $tipo]);
    }

    private static function excel(array $filas): string
    {
        $archivos = ExcelCalificaciones::archivos($filas);
        $datos = $directorio = '';
        foreach ($archivos as $nombre => $xml) {
            $parte = gzdeflate($xml);
            $cabecera = pack('vvvvvVVVvv', 20, 0, 8, 0, 33, crc32($xml), strlen($parte), strlen($xml), strlen($nombre), 0);
            $directorio .= "PK\1\2".pack('v', 20).$cabecera.pack('vvvVV', 0, 0, 0, 0, strlen($datos)).$nombre;
            $datos .= "PK\3\4".$cabecera.$nombre.$parte;
        }
        return $datos.$directorio."PK\5\6".pack('vvvvVVv', 0, 0, count($archivos), count($archivos), strlen($directorio), strlen($datos), 0);
    }

    public static function leer(string $contenido, string $formato): array
    {
        if ($formato === 'xlsx') {
            return self::leerExcel(self::descomprimir($contenido));
        }
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
        self::verificar(mb_check_encoding($contenido, 'UTF-8') && !preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $contenido));
        $archivo = fopen('php://temp', 'w+');
        fwrite($archivo, $contenido);
        rewind($archivo);
        $separador = str_contains(strtok($contenido, "\r\n"), ';') ? ';' : ',';
        $filas = [];
        while (($fila = fgetcsv($archivo, 0, $separador, '"', '')) !== false) {
            self::verificar(count($filas) < 10000 && count($fila) <= 1024);
            $filas[] = array_map(function ($valor) {
                return preg_match("/^'[\s]*[=+@'-]/u", $valor ?? '') ? substr($valor, 1) : $valor;
            }, $fila);
        }
        return $filas;
    }

    // Leer el directorio central sin extraer archivos al disco.
    private static function descomprimir(string $datos): array
    {
        $fin = strrpos($datos, "PK\5\6");
        self::verificar($fin !== false && strlen($datos) >= $fin + 22);
        $indice = unpack('vtotal/Vlongitud/Vinicio', $datos, $fin + 10);
        $posicion = $indice['inicio'];
        self::verificar($indice['total'] <= 64 && $posicion + $indice['longitud'] === $fin);
        $archivos = [];
        $restante = self::LIMITE;
        for ($i = 0; $i < $indice['total']; $i++) {
            self::verificar($posicion + 46 <= $fin && substr($datos, $posicion, 4) === "PK\1\2");
            $parte = unpack('vflags/vmetodo/Vfecha/Vcrc/Vtamano/Voriginal/vnombre/vextra/vcomentario', $datos, $posicion + 8);
            $offset = unpack('V', $datos, $posicion + 42)[1];
            $nombre = substr($datos, $posicion + 46, $parte['nombre']);
            $posicion += 46 + $parte['nombre'] + $parte['extra'] + $parte['comentario'];
            self::verificar(!isset($archivos[$nombre]) && !($parte['flags'] & 1) && $offset + 30 <= $indice['inicio']
                && substr($datos, $offset, 4) === "PK\3\4" && $parte['original'] <= $restante
                && !preg_match('/vba|macrosheets|externalLinks|embeddings|\.bin$/i', $nombre));
            $local = unpack('vnombre/vextra', $datos, $offset + 26);
            $inicio = $offset + 30 + $local['nombre'] + $local['extra'];
            self::verificar($inicio + $parte['tamano'] <= $indice['inicio'] && in_array($parte['metodo'], [0, 8]));
            $bloque = substr($datos, $inicio, $parte['tamano']);
            $xml = $parte['metodo'] ? @gzinflate($bloque, max(1, $parte['original'])) : $bloque;
            self::verificar($xml !== false && strlen($xml) === $parte['original'] && crc32($xml) === $parte['crc']
                && !preg_match('/<!DOCTYPE|macroEnabled|vbaProject/i', $xml) && !str_contains($xml, "\0"));
            $restante -= strlen($xml);
            $archivos[$nombre] = $xml;
        }
        self::verificar($posicion === $fin && isset($archivos['[Content_Types].xml'], $archivos['xl/workbook.xml'], $archivos['xl/worksheets/sheet1.xml']));
        return $archivos;
    }

    private static function leerExcel(array $archivos): array
    {
        $textos = $hojas = [];
        foreach (['xl/workbook.xml', 'xl/sharedStrings.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml', 'xl/worksheets/sheet3.xml'] as $nombre) {
            if (!isset($archivos[$nombre])) {
                continue;
            }
            $documento = new DOMDocument();
            self::verificar(@$documento->loadXML($archivos[$nombre], LIBXML_NONET) && !$documento->doctype);
            $xpath = new DOMXPath($documento);
            self::verificar(!$xpath->query('//*[local-name()="f" or (local-name()="definedName" and not(@name="_xlnm._FilterDatabase" and @hidden="1"))]')->length);
            if ($nombre === 'xl/workbook.xml') {
                $cantidad = $xpath->query('//*[local-name()="sheet"]')->length;
                self::verificar(in_array($cantidad, [1, 3], true));
            }
            foreach ($xpath->query('//*[local-name()="si"]') as $texto) {
                $textos[] = $texto->textContent;
            }
            $filas = [];
            foreach ($xpath->query('//*[local-name()="sheetData"]/*[local-name()="row"]') as $fila) {
                $numero = (int) $fila->getAttribute('r');
                self::verificar($numero > 0 && $numero <= 10000 && !isset($filas[$numero - 1]));
                $filas[$numero - 1] = [];
                foreach ($xpath->query('./*[local-name()="c"]', $fila) as $celda) {
                    self::verificar(preg_match('/^([A-Z]{1,3})([1-9]\d*)$/D', $celda->getAttribute('r'), $ref) && (int) $ref[2] === $numero);
                    $columna = 0;
                    foreach (str_split($ref[1]) as $letra) {
                        $columna = $columna * 26 + ord($letra) - 64;
                    }
                    $tipo = $celda->getAttribute('t');
                    self::verificar($columna <= 1024 && !isset($filas[$numero - 1][$columna - 1]) && in_array($tipo, ['', 'inlineStr', 's', 'n'], true));
                    $valor = $celda->textContent;
                    self::verificar($tipo !== 's' || isset($textos[$valor]));
                    $filas[$numero - 1][$columna - 1] = $tipo === 's' ? $textos[$valor] : $valor;
                }
            }
            if (strpos($nombre, 'xl/worksheets/') === 0) {
                $hojas[] = $filas;
            }
        }
        self::verificar(count($hojas) === $cantidad);
        return $cantidad === 1 ? $hojas[0] : compact('hojas');
    }
}

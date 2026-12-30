<?php

namespace App\Services;

class ExcelCalificaciones
{
    private const XML = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public static function archivos(array $hojas): array
    {
        $relaciones = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $inicio = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $tipos = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>';
        $libro = '<workbook xmlns="'.self::XML.'" xmlns:r="'.$relaciones.'"><sheets>';
        $enlaces = $inicio.'<Relationship Id="estilos" Type="'.$relaciones.'/styles" Target="styles.xml"/>';
        $archivos = ['_rels/.rels' => $inicio.'<Relationship Id="rId1" Type="'.$relaciones.'/officeDocument" Target="xl/workbook.xml"/></Relationships>'];
        $tipos .= '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $numero = 0;
        foreach ($hojas as $nombre => $hoja) {
            $numero++;
            $estado = $nombre === 'Metadatos' ? ' state="veryHidden"' : '';
            $libro .= '<sheet name="'.$nombre.'" sheetId="'.$numero.'"'.$estado.' r:id="rId'.$numero.'"/>';
            $ruta = 'worksheets/sheet'.$numero.'.xml';
            $enlaces .= '<Relationship Id="rId'.$numero.'" Type="'.$relaciones.'/worksheet" Target="'.$ruta.'"/>';
            $tipos .= '<Override PartName="/xl/'.$ruta.'" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $archivos['xl/'.$ruta] = self::hoja($hoja);
        }
        $archivos['[Content_Types].xml'] = $tipos.'</Types>';
        $archivos['xl/workbook.xml'] = $libro.'</sheets></workbook>';
        $archivos['xl/_rels/workbook.xml.rels'] = $enlaces.'</Relationships>';
        $archivos['xl/styles.xml'] = self::estilos($hojas['Calificaciones']['decimales'] ?? 0);
        return $archivos;
    }

    private static function estilos(int $decimales): string
    {
        $formato = $decimales ? '0.'.str_repeat('0', $decimales) : '0';
        $xml = '<styleSheet xmlns="'.self::XML.'"><numFmts count="1"><numFmt numFmtId="164" formatCode="'.$formato.'"/></numFmts>'
            .'<fonts count="3"><font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="14"/><color rgb="FF30465C"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE9EDF1"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="2"><border/><border><bottom style="thin"><color rgb="FFE0E4E8"/></bottom></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>';
        foreach ([[1,0,0,0], [0,0,0,0], [2,2,1,0], [0,0,1,0], [0,0,1,164]] as [$fuente,$fondo,$borde,$formato]) {
            $xml .= '<xf fontId="'.$fuente.'" fillId="'.$fondo.'" borderId="'.$borde.'" numFmtId="'.$formato.'" xfId="0" applyAlignment="1" applyNumberFormat="1">'
                .'<alignment vertical="center" wrapText="1"'.($formato ? ' horizontal="center"' : '').'/></xf>';
        }
        return $xml.'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private static function columna(int $indice): string
    {
        $letras = '';
        for ($n = $indice + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letras = chr(65 + ($n - 1) % 26).$letras;
        }
        return $letras;
    }

    private static function hoja(array $hoja): string
    {
        $tabla = $hoja['tabla'];
        $visible = isset($hoja['titulo']);
        $xml = '<worksheet xmlns="'.self::XML.'">';
        if ($visible) {
            $ultima = self::columna(count($tabla[0]) - 1);
            $xml .= '<sheetViews><sheetView workbookViewId="0" showGridLines="0">'
                .'<pane xSplit="1" ySplit="3" topLeftCell="B4" activePane="bottomRight" state="frozen"/>'
                .'<selection pane="bottomRight" activeCell="B4" sqref="B4"/></sheetView></sheetViews><cols>';
            foreach ($tabla[0] as $i => $nombre) {
                $ancho = $i === 0 ? 34 : (in_array($nombre, ['Observaciones', 'Justificación']) ? 44 : 24);
                $xml .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$ancho.'" customWidth="1"/>';
            }
            $xml .= '</cols>';
            array_unshift($tabla, [$hoja['titulo']], [$hoja['subtitulo']]);
        }
        $xml .= '<sheetData>';
        foreach ($tabla as $indice => $fila) {
            $numero = $indice + 1;
            $altura = [26, 32, 36][$indice] ?? 19;
            $xml .= '<row r="'.$numero.'"'.($visible ? ' ht="'.$altura.'" customHeight="1"' : '').'>';
            foreach ($fila as $columna => $valor) {
                $celda = self::columna($columna).$numero;
                $estilo = $visible ? min($numero, 4) : 0;
                if ($numero > 3 && isset($hoja['decimales']) && in_array($columna, $hoja['numericas'], true)) {
                    $valor = str_replace(',', '.', $valor ?? '');
                    if (is_numeric($valor)) {
                        $xml .= '<c r="'.$celda.'" s="5"><v>'.$valor.'</v></c>';
                        continue;
                    }
                    $estilo = 5;
                }
                $texto = htmlspecialchars($valor ?? '', ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
                $xml .= '<c r="'.$celda.'" s="'.$estilo.'" t="inlineStr"><is><t xml:space="preserve">'.$texto.'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';
        if ($visible) {
            $xml .= '<autoFilter ref="A3:'.$ultima.count($tabla).'"/><mergeCells count="2">'
                .'<mergeCell ref="A1:'.$ultima.'1"/><mergeCell ref="A2:'.$ultima.'2"/></mergeCells>';
        }
        return $xml.'</worksheet>';
    }
}


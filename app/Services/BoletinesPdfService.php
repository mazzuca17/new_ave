<?php

namespace App\Services;

use Dompdf\Dompdf;
use Illuminate\Support\Facades\Storage;

class BoletinesPdfService
{
    public static function logo($institucion)
    {
        $archivo = $institucion->image_profile;
        if (!$archivo || str_contains($archivo, '..')) {
            return null;
        }
        $disco = Storage::disk('public');
        if (!$disco->exists($archivo)) {
            return null;
        }
        $imagen = $disco->get($archivo);
        $tipo = @getimagesizefromstring($imagen)['mime'] ?? null;
        return in_array($tipo, ['image/jpeg', 'image/png']) ? 'data:'.$tipo.';base64,'.base64_encode($imagen) : null;
    }

    public static function descargar($institucion, $filas, $boletin, $consolidado = false)
    {
        $pdf = new Dompdf();
        $pdf->setPaper('A4');
        $pdf->loadHtml(view('school.boletin-pdf', compact('institucion', 'filas', 'boletin', 'consolidado'))->render(), 'UTF-8');
        $pdf->render();
        $lienzo = $pdf->getCanvas();
        $lienzo->page_text(460, 805, 'Página {PAGE_NUM} de {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 9);
        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.($boletin ? 'boletin' : 'informe').'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

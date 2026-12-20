@php($servicio = app(\App\Services\ResponsabilidadAlumnoService::class))
<p class="mb-3">Acceso efectivo: {{ $servicio->efectiva($r) ? 'Sí' : 'No' }}.</p>
@if($servicio->edad($r) === 'desconocida')
    <p class="alert alert-info" role="status">La habilitación queda pendiente hasta contar con una edad válida del alumno. Esta pantalla no permite corregir su identidad global.</p>
@elseif($servicio->edad($r) === 'adulto' && (!$r->consentimiento_at || $r->consentimiento_retirado_at))
    <p class="alert alert-info" role="status">La habilitación requiere el consentimiento explícito y vigente del alumno adulto.</p>
@endif

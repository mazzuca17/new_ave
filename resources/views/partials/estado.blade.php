@php
    $claseEstado = [
        'activa' => 'success', 'activo' => 'success', 'aceptada' => 'success', 'aprobada' => 'success',
        'cursando' => 'success', 'aprobado' => 'success', 'retirado' => 'default',
        'pendiente' => 'warning', 'suspendida' => 'warning', 'revision' => 'warning',
        'revocada' => 'danger', 'finalizada' => 'danger', 'cerrada' => 'danger', 'vencida' => 'danger',
    ][$estado] ?? 'default';
@endphp
<span class="badge badge-{{ $claseEstado }}">{{ ucfirst($estado) }}</span>

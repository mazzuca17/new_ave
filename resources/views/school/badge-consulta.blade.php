@php
    $tipo = match (true) {
        in_array($texto, ['No aprobado', 'Ausente']), str_starts_with($texto, 'Retirado') => 'danger',
        in_array($texto, ['Pendiente', 'Borrador']), str_starts_with($texto, 'En revisión'), str_starts_with($texto, 'Cerrado pendiente') => 'warning',
        default => 'light',
    };
@endphp
<span class="badge badge-{{ $tipo }}">{{ $texto }}</span>

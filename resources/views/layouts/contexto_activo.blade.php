@php
    $contextoIndicador = request()->attributes->get('institution_context')
        ?? app(\App\Services\InstitutionContextService::class)->obtenerContexto(Auth::user());
@endphp
@if ($contextoIndicador)
    <div class="ave-contexto-activo" style="overflow-wrap: anywhere; white-space: normal;">
        <strong class="d-block">{{ $contextoIndicador['school']->name }}</strong>
        <span class="d-block">{{ $contextoIndicador['role']->name }}</span>
    </div>
@elseif (app(\App\Services\InstitutionContextService::class)->esSuperadmin(Auth::user()))
    <div class="ave-contexto-activo"><strong>Superadmin</strong></div>
@endif
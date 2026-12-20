@php
    $contextoNavegacion = null;
    $rolEncabezado = null;
    if (Auth::check()) {
        $servicioContextoEncabezado = app(\App\Services\InstitutionContextService::class);
        $contextoNavegacion = request()->attributes->get('institution_context')
            ?? $servicioContextoEncabezado->obtenerContexto(Auth::user());
        $rolEncabezado = $servicioContextoEncabezado->rolActivo(Auth::user())
            ?? optional($contextoNavegacion['role'] ?? null)->name;
    }
@endphp
@include('layouts.encabezado')
@auth
    @include('layouts.left-sidebar')
@endauth

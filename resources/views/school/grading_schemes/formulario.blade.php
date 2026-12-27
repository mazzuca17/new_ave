@extends('layouts.app_system')

@section('content')
<div class="content">
    <div class="page-inner">
        <h4 class="page-title mb-4">{{ $esquema->exists ? 'Editar esquema' : 'Nuevo esquema' }}</h4>
        @include('partials.mensajes')
        @include('school.grading_schemes.campos')
        <script src="{{ asset('js/configuracion-calificaciones.js') }}"></script>
    </div>
</div>
@endsection

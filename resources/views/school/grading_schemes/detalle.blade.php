@extends('layouts.app_system')

@section('content')
<div class="content">
    <div class="page-inner">
        <h4 class="page-title mb-4">Esquemas de calificación</h4>
        @include('partials.mensajes')
        <a class="btn btn-secondary mb-3" href="{{ route('school.grading_schemes.index') }}">Volver al listado</a>
        @include('school.grading_schemes.consulta')
    </div>
</div>
@endsection

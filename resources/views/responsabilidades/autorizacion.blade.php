@extends('layouts.app_system')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')
    <div class="content ave-presentacion">
        <div class="page-inner">
            <div class="row justify-content-center">
                <div class="col-12">
                    <div class="page-header mb-4">
                        <h4 class="page-title">Responsabilidad autorizada</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            <p>Alumno: {{ $r->alumno->user->name }} {{ $r->alumno->user->last_name }}.</p>
                            <p>Institución: {{ $r->institucion->name }}.</p>
                            <p>Tu responsabilidad está vigente para este alumno. Los módulos de información académica, médica y comunicaciones no forman parte de esta pantalla.</p>
                            <a href="{{ route('responsabilidades.show', $r->id) }}" class="btn btn-link px-0 mr-3 mb-2">Ver mi autorización</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

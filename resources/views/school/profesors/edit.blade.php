@extends('layouts.app_system')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')
    <div class="content ave-presentacion">
        <div class="page-inner">
            <div class="page-header"><h4 class="page-title">Datos del Docente</h4></div>
            <div class="row justify-content-center">
                <div class="col-md-10">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title">Identidad del docente</h5></div>
                        <div class="card-body">
                            @include('school.partials.datos_personales', ['usuario' => $docente->user])
                        </div>
                        <div class="card-footer d-flex flex-wrap justify-content-end">
                            <a href="{{ route('school.docentes.index') }}" class="btn btn-primary">Volver a la lista</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@extends('layouts.global')
@section('titulo', 'Acceso denegado | AVE')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')
    <div class="content ave-presentacion">
        <div class="page-inner">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="page-header mb-4">
                        <h4 class="page-title">Acceso denegado</h4>
                    </div>
                    <div class="card">
                        <div class="card-body text-center py-5">
                            <i class="fas fa-lock text-warning fa-3x mb-3" aria-hidden="true">
                            </i>
                            <p class="text-muted">Error 403</p>
                            <p>{{ isset($exception) && $exception->getMessage() ? $exception->getMessage() : 'No tenés permisos para acceder a este recurso.' }}</p>
                            @auth
                                <a class="btn btn-secondary" href="{{ route('institution.context.index') }}">Seleccionar contexto institucional</a>
                            @else
                                <a class="btn btn-primary" href="{{ route('login') }}">Volver al inicio de sesión</a>
                            @endauth
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

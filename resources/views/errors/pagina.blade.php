@extends('layouts.global')
@php
    $codigo = $exception->getStatusCode();
    [$titulo, $mensaje] = __('http.'.$codigo);
    if (in_array($codigo, [403, 409], true) && $exception->getMessage()
        && !$exception->getPrevious() && !$exception instanceof \Spatie\Permission\Exceptions\UnauthorizedException) {
        $mensaje = $exception->getMessage();
    }
@endphp
@section('titulo', $titulo.' | AVE')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')
    <div class="content ave-presentacion">
        <div class="page-inner">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="page-header mb-4">
                        <h4 class="page-title">{{ $titulo }}</h4>
                    </div>
                    <div class="card">
                        <div class="card-body text-center py-5">
                            <i class="fas {{ $codigo === 403 ? "fa-lock" : "fa-exclamation-triangle" }} text-warning fa-3x mb-3" aria-hidden="true">
                            </i>
                            <p class="text-muted">Error {{ $codigo }}</p>
                            <p>{{ $mensaje }}</p>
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

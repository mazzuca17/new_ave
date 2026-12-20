@extends('layouts.global')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')
    <div class="content ave-presentacion">
        <div class="page-inner">
            <div class="row justify-content-center">
                <div class="col-xl-10">
                    <div class="page-header mb-4">
                        <h4 class="page-title">Mis designaciones administrativas</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            @isset($token)
                                <h5 class="card-title mb-3">Confirmar designación: {{ $designacion->institucion->name }}</h5>
                                <p>Estado institucional: @include('partials.estado', ['estado' => $designacion->institucion->estado]). Aceptar asigna el rol Colegio y no activa la institución ni modifica tus otros roles.</p>
                                <p>Si tu cuenta no tiene una institución legacy inicial, se establecerá ésta. Si ya tiene otra, no se cambiará ni se habilitarán módulos legacy alternativos.</p>
                                <form method="POST" action="{{ route('designaciones.aceptar', $designacion->id) }}" class="mb-3">
                                    @csrf @include('invitaciones.contexto')
                                    <input type="hidden" name="token" value="{{ $token }}">
                                    <button class="btn btn-success mr-2 mb-2">Aceptar expresamente la designación</button>
                                    <a class="btn btn-secondary mb-2" href="{{ route('designaciones.index') }}">Cancelar</a>
                                </form>
                            @else
                                @forelse($designaciones as $d)
                                    <div class="border-bottom pb-3 mb-3">
                                        <p>{{ $d->institucion->name }} — @include('partials.estado', ['estado' => $d->institucion->estado]) — Designación @include('partials.estado', ['estado' => $d->estado])</p>
                                        @if($d->estado === 'pendiente')
                                            <form method="POST" action="{{ route('designaciones.preparar', $d->id) }}" class="mb-3">
                                                @csrf @include('invitaciones.contexto')
                                                <button class="btn btn-primary">Revisar aceptación</button>
                                            </form>
                                        @endif
                                    </div>
                                @empty
                                    <p class="text-center text-muted py-4">No tenés designaciones registradas.</p>
                                @endforelse
                            @endisset
                            <a href="{{ route('home', ['continuar' => 1]) }}" class="btn btn-secondary mt-3">Continuar con mis perfiles</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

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
                        <h4 class="page-title">Mis invitaciones institucionales</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            <p>Revisá cada solicitud antes de aceptar. Tus datos personales y tus otros vínculos no se modificarán.</p>
                            <div class="list-group mb-3">
                                @forelse ($invitaciones as $invitacion)
                                    <a href="{{ route('invitaciones.show', $invitacion->id) }}" class="list-group-item">
                                    {{ $invitacion->school->name }} — {{ $invitacion->rol_solicitado }} — @include('partials.estado', ['estado' => $invitacion->estado_efectivo])
                                    </a>
                                @empty
                                    <p class="text-center text-muted py-4">No tenés invitaciones registradas.</p>
                                @endforelse
                            </div>
                            {{ $invitaciones->links() }}
                            <a href="{{ route('home', ['continuar' => 1]) }}" class="btn btn-secondary mt-3">Continuar con mis perfiles</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

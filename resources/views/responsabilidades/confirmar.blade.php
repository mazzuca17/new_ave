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
                        <h4 class="page-title">Confirmar decisión: {{ $accion }}</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            <p>Institución: {{ $r->institucion->name }}. Alumno: {{ $r->alumno->user->name }} {{ $r->alumno->user->last_name }}.</p>
                            <p>Responsable: {{ optional($r->destinatario)->name }} {{ optional($r->destinatario)->last_name }}.</p>
                            <p>La decisión afecta únicamente esta responsabilidad. No modifica otras relaciones ni roles.</p>
                            <form method="POST" action="{{ route('responsabilidades.responder', $r->id) }}" class="mb-3">
                                @csrf
                                @include('invitaciones.contexto')
                                <input type="hidden" name="accion" value="{{ $accion }}">
                                <input type="hidden" name="token" value="{{ $token }}">
                                <button class="btn {{ $accion === 'retirar' ? 'btn-danger' : 'btn-success' }} mr-2 mb-2">Confirmar {{ $accion }}</button>
                                <a class="btn btn-secondary mb-2" href="{{ route('responsabilidades.show', $r->id) }}">Cancelar</a>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

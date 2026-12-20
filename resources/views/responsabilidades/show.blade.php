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
                        <h4 class="page-title">Responsabilidad institucional</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('responsabilidades.mensajes')
                            <p>Institución: {{ $r->institucion->name }}.</p>
                            <p>Alumno: {{ $r->alumno->user->name }} {{ $r->alumno->user->last_name }}.</p>
                            <p>Responsable propuesto: {{ optional($r->destinatario)->name }} {{ optional($r->destinatario)->last_name }}.</p>
                            <p>Parentesco declarado: {{ str_replace('_', ' ', $r->parentesco_declarado) }}. Esta declaración no acredita representación.</p>
                            <p>Estado: @include('partials.estado', ['estado' => $r->estado]). Aprobación: {{ $r->aprobada_at }}. Aceptación: {{ $r->aceptada_at ?? 'Pendiente' }}.</p>
                            @include('responsabilidades.estado_acceso')
                            @if(auth()->id() === $r->destinatario_id)
                                @php($acciones = $r->estado === 'aprobada' ? ['aceptar' => 'Revisar aceptación como responsable'] : [])
                            @else
                                @php($acciones = app(\App\Services\ResponsabilidadAlumnoService::class)->edad($r) === 'adulto'
                                ? ['consentir' => 'Revisar consentimiento de acceso', 'retirar' => 'Retirar mi consentimiento'] : [])
                            @endif
                            @foreach($acciones as $accion => $texto)
                                <form method="POST" action="{{ route('responsabilidades.preparar', $r->id) }}" class="mb-3">
                                    @csrf
                                    @include('invitaciones.contexto')
                                    <input type="hidden" name="accion" value="{{ $accion }}">
                                    <button class="btn {{ $accion === 'retirar' ? 'btn-outline-danger' : 'btn-primary' }}">{{ $texto }}</button>
                                </form>
                            @endforeach
                            <a href="{{ route('responsabilidades.index') }}" class="btn btn-link px-0 mr-3 mb-2">Volver</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

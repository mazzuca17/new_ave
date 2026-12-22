@extends('layouts.global')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')
    <div class="content ave-presentacion pt-5 mt-3">
        <div class="page-inner">
            <div class="row justify-content-center">
                <div class="col-xl-10">
                    <div class="d-flex flex-wrap align-items-center justify-content-between mb-4">
                        <h1 class="page-title mb-2">Responsabilidad institucional</h1>
                        <a href="{{ route('responsabilidades.index') }}" class="btn btn-outline-secondary mb-2"><i class="fas fa-arrow-left mr-1" aria-hidden="true"></i> Volver</a>
                    </div>
                    <div class="card">
                        <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
                            <h2 class="card-title mb-0 mr-2">Datos de la responsabilidad</h2>
                            @include('partials.estado', ['estado' => $r->estado])
                        </div>
                        <div class="card-body">
                            @include('responsabilidades.mensajes')
                            <dl class="row mb-0">
                                <div class="col-sm-6 mb-3">
                                    <dt class="text-muted font-weight-normal">Alumno</dt>
                                    <dd class="font-weight-bold mb-0">{{ $r->alumno->user->name }} {{ $r->alumno->user->last_name }}</dd>
                                </div>
                                <div class="col-sm-6 mb-3">
                                    <dt class="text-muted font-weight-normal">Institución</dt>
                                    <dd class="font-weight-bold mb-0">{{ $r->institucion->name }}</dd>
                                </div>
                                <div class="col-sm-6 mb-3">
                                    <dt class="text-muted font-weight-normal">Responsable propuesto</dt>
                                    <dd class="font-weight-bold mb-0">{{ optional($r->destinatario)->name }} {{ optional($r->destinatario)->last_name }}</dd>
                                </div>
                                <div class="col-sm-6 mb-3">
                                    <dt class="text-muted font-weight-normal">Parentesco declarado</dt>
                                    <dd class="font-weight-bold mb-0">{{ ucfirst(str_replace('_', ' ', $r->parentesco_declarado)) }}</dd>
                                    <small class="text-muted">Esta declaración no acredita representación.</small>
                                </div>
                            </dl>
                        </div>
                    </div>
                    @php($servicio = app(\App\Services\ResponsabilidadAlumnoService::class))
                    @php($edad = $servicio->edad($r))
                    <div class="card">
                        <div class="card-header">
                            <h2 class="card-title mb-0">Aprobación y habilitación</h2>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-sm-6 mb-3">
                                    <div class="border rounded p-3 h-100">
                                        <h3 class="h6 font-weight-bold">Aprobación institucional</h3>
                                        <span class="badge badge-{{ $r->aprobada_at ? 'success' : 'warning' }}">{{ $r->aprobada_at ? 'Registrada' : 'Pendiente' }}</span>
                                        @if($r->aprobada_at)
                                            <p class="text-muted mb-0 mt-2">{{ $r->aprobada_at->locale('es')->isoFormat('D [de] MMMM [de] YYYY, HH:mm') }}</p>
                                        @endif
                                    </div>
                                </div>
                                <div class="col-sm-6 mb-3">
                                    <div class="border rounded p-3 h-100">
                                        <h3 class="h6 font-weight-bold">Aceptación del responsable</h3>
                                        <span class="badge badge-{{ $r->aceptada_at ? 'success' : 'warning' }}">{{ $r->aceptada_at ? 'Registrada' : 'Pendiente' }}</span>
                                        @if($r->aceptada_at)
                                            <p class="text-muted mb-0 mt-2">{{ $r->aceptada_at->locale('es')->isoFormat('D [de] MMMM [de] YYYY, HH:mm') }}</p>
                                        @endif
                                    </div>
                                </div>
                                <div class="col-sm-6 mb-3">
                                    <div class="border rounded p-3 h-100">
                                        <h3 class="h6 font-weight-bold">Consentimiento del alumno adulto</h3>
                                        @if($r->consentimiento_retirado_at)
                                            <span class="badge badge-danger">Retirado</span>
                                            <p class="text-muted mb-0 mt-2">{{ $r->consentimiento_retirado_at->locale('es')->isoFormat('D [de] MMMM [de] YYYY, HH:mm') }}</p>
                                        @elseif($edad === 'menor')
                                            <span class="badge badge-default">No requerido</span>
                                        @elseif($r->consentimiento_at)
                                            <span class="badge badge-success">Registrado</span>
                                            <p class="text-muted mb-0 mt-2">{{ $r->consentimiento_at->locale('es')->isoFormat('D [de] MMMM [de] YYYY, HH:mm') }}</p>
                                        @else
                                            <span class="badge badge-warning">Pendiente</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="col-sm-6 mb-3">
                                    <div class="border rounded p-3 h-100">
                                        <h3 class="h6 font-weight-bold">Vigencia del acceso</h3>
                                        @include('responsabilidades.estado_acceso')
                                    </div>
                                </div>
                            </div>
                            @if(auth()->id() === $r->destinatario_id)
                                @php($acciones = $r->estado === 'aprobada' ? ['aceptar' => 'Revisar aceptación como responsable'] : [])
                            @else
                                @php($acciones = $edad === 'adulto'
                                ? ['consentir' => 'Revisar consentimiento de acceso', 'retirar' => 'Retirar mi consentimiento'] : [])
                            @endif
                            @if($acciones)
                                <div class="border-top pt-3">
                                    <h3 class="h6 font-weight-bold mb-3">Acciones disponibles</h3>
                                    @foreach($acciones as $accion => $texto)
                                        <form method="POST" action="{{ route('responsabilidades.preparar', $r->id) }}" class="d-inline-block mr-2 mb-2">
                                            @csrf
                                            @include('invitaciones.contexto')
                                            <input type="hidden" name="accion" value="{{ $accion }}">
                                            <button class="btn {{ $accion === 'retirar' ? 'btn-outline-danger' : 'btn-primary' }}">{{ $texto }}</button>
                                        </form>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

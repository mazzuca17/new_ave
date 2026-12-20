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
                        <h4 class="page-title">Solicitud de vinculación</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            <p>
                            <strong>Institución:</strong> {{ $invitacion->school->name }}</p>
                            <p>
                            <strong>Perfil solicitado:</strong> {{ $invitacion->rol_solicitado }}</p>
                            <p>
                            <strong>Estado:</strong> @include('partials.estado', ['estado' => $invitacion->estado_efectivo])</p>
                            <p>
                            <strong>Vigencia hasta:</strong> {{ $invitacion->expires_at }}</p>
                            @if ($invitacion->cursoCiclo)
                                <p>
                                <strong>Curso y ciclo lectivo:</strong> {{ $invitacion->cursoCiclo->Cursos->name }} — {{ $invitacion->cursoCiclo->AcademicYear->name }}</p>
                            @endif
                            <p>Aceptar incorpora únicamente el perfil indicado. No modifica tus credenciales, tus datos globales ni tus otros vínculos.</p>
                            @if (!auth()->user()->hasVerifiedEmail())
                                <div class="alert alert-info">Antes de aceptar, verificá el correo de tu cuenta.</div>
                                <form action="{{ route('verification.resend') }}" method="POST">
                                    @csrf
                                    <button class="btn btn-primary">Solicitar verificación de correo</button>
                                </form>
                            @elseif ($invitacion->estado_efectivo === 'pendiente')
                                <p>La aceptación automática está habilitada sólo para titulares con edad registrada de al menos {{ config('invitaciones.edad_minima') }} años. No representa un circuito de aceptación por tutores.</p>
                                <form action="{{ route('invitaciones.preparar', $invitacion->id) }}" method="POST">
                                    @csrf
                                    @include('invitaciones.contexto')
                                    <button class="btn btn-primary">Revisar y confirmar aceptación</button>
                                </form>
                            @endif
                            <a href="{{ route('invitaciones.index') }}" class="btn btn-secondary mt-3">Volver a mis invitaciones</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

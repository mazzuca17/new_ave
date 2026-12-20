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
                        <h4 class="page-title">Confirmar vinculación institucional</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            <p>Vas a aceptar el perfil <strong>{{ $invitacion->rol_solicitado }}</strong> en <strong>{{ $invitacion->school->name }}</strong>.</p>
                            @if ($invitacion->cursoCiclo)
                                <p>Curso y ciclo lectivo: {{ $invitacion->cursoCiclo->Cursos->name }} — {{ $invitacion->cursoCiclo->AcademicYear->name }}.</p>
                            @endif
                            <p>Tu identidad, tus credenciales y tu historial anterior se conservarán.</p>
                            <form action="{{ route('invitaciones.aceptar', $invitacion->id) }}" method="POST" autocomplete="off">
                                @csrf
                                @include('invitaciones.contexto')
                                <input type="hidden" name="token" value="{{ $token }}">
                                <button class="btn btn-success mr-2 mb-2">Aceptar vinculación</button>
                                <a href="{{ route('invitaciones.show', $invitacion->id) }}" class="btn btn-secondary mr-2 mb-2">Cancelar</a>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

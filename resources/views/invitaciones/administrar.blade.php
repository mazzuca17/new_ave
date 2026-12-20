@extends('layouts.app_system')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')
    <div class="content ave-presentacion">
        <div class="page-inner">
            <div class="row justify-content-center">
                <div class="col-12">
                    <div class="page-header mb-4">
                        <h4 class="page-title">Solicitudes de vinculación institucional</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            <p>Las solicitudes no confirman si existe una cuenta. El titular debe aceptar desde su sesión.</p>
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <th>Referencia</th>
                                            <th>Perfil</th>
                                            <th>Estado</th>
                                            <th>Vigencia</th>
                                            <th>Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($invitaciones as $invitacion)
                                            <tr>
                                                <td>{{ $invitacion->id }}</td>
                                                <td>{{ $invitacion->rol_solicitado }}</td>
                                                <td>@include('partials.estado', ['estado' => $invitacion->estado_efectivo])</td>
                                                <td>{{ $invitacion->expires_at }}</td>
                                                <td>@if ($invitacion->estado === 'pendiente')
                                                        <form action="{{ route('school.invitaciones.revocar', $invitacion->id) }}" method="POST">
                                                            @csrf
                                                            @include('invitaciones.contexto')
                                                            <button class="btn btn-outline-danger btn-sm">Revocar solicitud</button>
                                                        </form>
                                                    @endif</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="text-center text-muted py-4">Sin solicitudes registradas.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            {{ $invitaciones->links() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

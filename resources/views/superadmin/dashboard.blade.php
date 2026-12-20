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
                        <h4 class="page-title">Instituciones</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            <a href="{{ route('admin.schools.create') }}" class="btn btn-primary mb-3">Crear institución</a>
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID institucional</th>
                                            <th>Nombre</th>
                                            <th>Estado</th>
                                            <th>Administradores operativos</th>
                                            <th>Gestión</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($schools as $item)
                                            @php($cantidad = app(\App\Services\CicloInstitucionalService::class)->administradores($item)->count())
                                            <tr>
                                                <td>{{ $item->id }}</td>
                                                <td>{{ $item->name }}</td>
                                                <td>@include('partials.estado', ['estado' => $item->estado])</td>
                                                <td>{{ $cantidad }} @if($cantidad === 0) — Requiere recuperación mediante Superadmin @endif</td>
                                                <td>
                                                    <a href="{{ route('admin.schools.edit', $item->id) }}" class="btn btn-link px-0 mr-3 mb-2">Configurar, administrar y consultar historial</a>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="text-center text-muted py-4">Sin instituciones registradas.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

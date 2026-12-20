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
                        <h4 class="page-title">Mis responsabilidades y consentimientos</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('responsabilidades.mensajes')
                            <p>La aprobación institucional, la aceptación del responsable y el consentimiento del alumno adulto son decisiones independientes.</p>
                            <ul class="list-group list-group-flush mb-3">
                                @forelse($responsabilidades as $r)
                                    <li class="list-group-item px-0">
                                        <a href="{{ route('responsabilidades.show', $r->id) }}" class="btn btn-link px-0 mr-3 mb-2">{{ $r->institucion->name }} — @include('partials.estado', ['estado' => $r->estado])</a>
                                    </li>
                                @empty
                                    <li class="list-group-item text-center text-muted py-4">No hay solicitudes aprobadas para revisar.</li>
                                @endforelse
                            </ul>
                            {{ $responsabilidades->links() }}
                            <a href="{{ route('institution.context.index') }}" class="btn btn-link px-0 mr-3 mb-2">Seleccionar contexto institucional</a>
                            <a href="{{ route('home', ['continuar' => 1]) }}" class="btn btn-secondary mt-3">Continuar con mis perfiles</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

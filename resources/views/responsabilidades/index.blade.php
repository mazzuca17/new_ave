@extends('layouts.global')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')
    <div class="content ave-presentacion pt-5 mt-3">
        <div class="page-inner">
            <div class="row justify-content-center">
                <div class="col-xl-10">
                    <div class="mb-4">
                        <h1 class="page-title mb-2">Mis responsabilidades y consentimientos</h1>
                        <p class="text-muted mb-0">La aprobación institucional, la aceptación del responsable y el consentimiento del alumno adulto son decisiones independientes.</p>
                    </div>
                    @include('responsabilidades.mensajes')
                    @if (session('info'))
                        <div class="alert alert-info" role="alert">{{ session('info') }}</div>
                    @endif
                    <div class="row">
                        @forelse($responsabilidades as $r)
                            <div class="col-12 {{ $responsabilidades->count() === 1 ? 'col-md-8' : 'col-md-6' }} mb-3">
                                <div class="card h-100 mb-0">
                                    <div class="card-body d-flex flex-column">
                                        <div class="mb-3">
                                            @include('partials.estado', ['estado' => $r->estado])
                                        </div>
                                        <span class="text-muted small">Alumno</span>
                                        <h2 class="card-title mb-3">{{ $r->alumno->user->name }} {{ $r->alumno->user->last_name }}</h2>
                                        <span class="text-muted small">Institución</span>
                                        <p class="mb-3">{{ $r->institucion->name }}</p>
                                        @if($r->estado === 'aprobada' && auth()->id() === $r->destinatario_id)
                                            <p class="text-muted mb-3">Pendiente de tu aceptación.</p>
                                        @endif
                                        <div class="mt-auto pt-2">
                                            <a href="{{ route('responsabilidades.show', $r->id) }}" class="btn {{ $r->estado === 'aprobada' ? 'btn-primary' : 'btn-outline-primary' }}">
                                                {{ $r->estado === 'aprobada' ? 'Revisar responsabilidad' : 'Ver detalle' }}
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="col-12">
                                <div class="card">
                                    <div class="card-body text-center text-muted py-5">
                                        <i class="fas fa-users fa-2x mb-3" aria-hidden="true"></i>
                                        <p class="mb-0">No hay solicitudes aprobadas para revisar.</p>
                                    </div>
                                </div>
                            </div>
                        @endforelse
                    </div>
                    {{ $responsabilidades->links() }}
                    @if(app(\App\Services\InstitutionContextService::class)->contextosValidos(auth()->user())->contains(fn ($contexto) => $contexto['role']->name !== 'Padre'))
                        <div class="mt-3">
                            <a href="{{ route('home', ['continuar' => 1]) }}" class="btn btn-secondary">Continuar con mis perfiles</a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

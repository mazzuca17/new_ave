@extends('layouts.global')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
    <style>
        .ave-selector-perfiles .tarjeta-perfil {
            min-height: 250px;
            overflow-wrap: anywhere;
        }
        .ave-selector-perfiles .avatar-perfil {
            width: 88px;
            height: 88px;
            flex-shrink: 0;
            object-fit: cover;
            font-size: 1.75rem;
        }
    </style>
@endpush

@section('content')
    <div class="content ave-presentacion ave-selector-perfiles pt-5 mt-3">
        <div class="page-inner">
            <div class="text-center mb-4">
                <h1 class="page-title mb-2">Seleccionar contexto institucional</h1>
                <p class="text-muted mb-0">Elegí la institución y el rol con el que vas a continuar.</p>
            </div>
            @include('partials.mensajes')
            @php $activo = app(\App\Services\InstitutionContextService::class)->obtenerContexto(Auth::user()); @endphp
            <div class="row justify-content-center">
                @forelse ($contextos as $contexto)
                    @php $seleccionado = $activo && $activo['school_id'] === $contexto['school_id'] && $activo['role_id'] === $contexto['role_id']; @endphp
                    <form method="POST" action="{{ route('institution.context.switch') }}" class="col-12 {{ $contextos->count() === 1 ? 'col-sm-10 col-md-8 col-lg-6' : 'col-sm-6 col-xl-4' }} mb-3">
                        @csrf
                        <input type="hidden" name="school_id" value="{{ $contexto['school_id'] }}">
                        <input type="hidden" name="role_id" value="{{ $contexto['role_id'] }}">
                        <input type="hidden" name="context_token" value="{{ session(\App\Services\InstitutionContextService::SESSION_TOKEN) }}">
                        <button type="submit" class="tarjeta-perfil card btn bg-white border d-flex flex-column align-items-center justify-content-center w-100 h-100 text-center p-4 mb-0 {{ $seleccionado ? 'border-primary' : 'border-light' }}" aria-pressed="{{ $seleccionado ? 'true' : 'false' }}">
                            @if ($contexto['school']->image_profile)
                                <img src="{{ asset('storage/' . $contexto['school']->image_profile) }}" class="avatar-perfil rounded-circle mb-3" alt="">
                            @else
                                <span class="avatar-perfil rounded-circle bg-primary text-white mb-3 d-flex align-items-center justify-content-center">{{ mb_strtoupper(mb_substr($contexto['school']->name, 0, 2)) }}</span>
                            @endif
                            <strong class="h5 d-block w-100 mb-2 text-body">{{ $contexto['school']->name }}</strong>
                            <span class="badge badge-primary mx-auto mb-3">{{ $contexto['role']->name }}</span>
                            @if ($seleccionado)
                                <span class="d-block text-success"><i class="fas fa-check-circle" aria-hidden="true"></i> Contexto activo</span>
                            @else
                                <span class="d-block text-primary">Seleccionar perfil</span>
                            @endif
                        </button>
                    </form>
                @empty
                    <p class="text-muted">No hay perfiles institucionales disponibles.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection

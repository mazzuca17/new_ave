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
                        <h4 class="page-title">Seleccionar contexto institucional</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            <p>Elegí la institución y el rol con el que vas a continuar.</p>
                            @forelse ($contextos as $contexto)
                                <form method="POST" action="{{ route('institution.context.switch') }}" class="mb-3">
                                    @csrf
                                    <input type="hidden" name="school_id" value="{{ $contexto['school_id'] }}">
                                    <input type="hidden" name="role_id" value="{{ $contexto['role_id'] }}">
                                    <input type="hidden" name="context_token" value="{{ session(\App\Services\InstitutionContextService::SESSION_TOKEN) }}">
                                    <button type="submit" class="btn btn-primary btn-block text-left">
                                    {{ $contexto['school']->name }} — {{ $contexto['role']->name }}
                                    </button>
                                </form>
                            @empty
                                <div class="text-center text-muted py-4">No hay perfiles institucionales disponibles.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

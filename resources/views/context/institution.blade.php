@extends('layouts.app')

@section('content')
    <div class="container py-5">
        <h2>Seleccionar contexto institucional</h2>
        <p>Elegí la institución y el rol con el que vas a continuar.</p>

        @foreach ($contextos as $contexto)
            <form method="POST" action="{{ route('institution.context.switch') }}" class="mb-3">
                @csrf
                <input type="hidden" name="school_id" value="{{ $contexto['school_id'] }}">
                <input type="hidden" name="role_id" value="{{ $contexto['role_id'] }}">
                <input type="hidden" name="context_token" value="{{ session(\App\Services\InstitutionContextService::SESSION_TOKEN) }}">
                <button type="submit" class="btn btn-dark btn-block text-left">
                    {{ $contexto['school']->name }} — {{ $contexto['role']->name }}
                </button>
            </form>
        @endforeach
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/mensajeria-institucional.css') }}">
@endpush
<h2 class="page-title">Comunicados institucionales</h2>
<nav class="d-flex flex-wrap mb-2" aria-label="Comunicados">
    @if ($colegio)
        <a class="btn btn-primary mr-2 mb-2" href="{{ route('comunicados.create') }}"><i class="fas fa-pencil-alt mr-1"></i> Nuevo comunicado</a>
    @endif
    @foreach (($colegio ? ['muro' => 'Muro', 'borradores' => 'Borradores', 'archivados' => 'Archivados'] : ['muro' => 'Muro']) as $valor => $nombre)
        <a class="btn {{ ($estado ?? '') === $valor ? 'btn-secondary active' : 'btn-light' }} mr-2 mb-2" href="{{ route('comunicados.index', ['estado' => $valor]) }}">{{ $nombre }}</a>
    @endforeach
</nav>
@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if ($errors->any())
    <div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
@endif

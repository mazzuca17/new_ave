@extends('layouts.app_system')

@section('content')
    <div class="content mensajeria"><div class="page-inner">
        @include('comunicados.navegacion')
        <form method="GET" action="{{ route('comunicados.index') }}" class="card card-body mb-3">
            <input type="hidden" name="estado" value="{{ $estado }}">
            <label for="q">Buscar comunicados</label>
            <div class="input-group">
                <input class="form-control" type="search" id="q" name="q" maxlength="255" value="{{ request('q') }}" placeholder="Título o contenido">
                <div class="input-group-append"><button class="btn btn-primary">Buscar</button></div>
            </div>
        </form>
        @forelse ($comunicados as $comunicado)
            <article class="card"><div class="card-body" style="overflow-wrap: anywhere;">
                @include('forums.autor', ['autor' => $comunicado->autor, 'fecha' => $comunicado->publicado_at ?? $comunicado->updated_at])
                @if ($comunicado->destacado)<span class="badge badge-primary"><i class="fas fa-thumbtack"></i> Destacado</span>@endif
                @if (!$comunicado->publicado_at)<span class="badge badge-secondary">Borrador</span>@endif
                @if ($comunicado->archivado_at)<span class="badge badge-secondary">Archivado</span>@endif
                <h3 class="card-title mt-2"><a href="{{ route('comunicados.show', $comunicado->id) }}">{{ $comunicado->titulo ?: 'Sin título' }}</a></h3>
                <p style="white-space: pre-wrap;">{{ $comunicado->contenido }}</p>
                @include('comunicados.adjuntos')
                <a class="btn btn-light btn-sm" href="{{ route('comunicados.show', $comunicado->id) }}">Ver comunicado ({{ $comunicado->comentarios_count }} comentarios)</a>
            </div></article>
        @empty
            <div class="card card-body text-center text-muted py-4"><i class="fas fa-bullhorn fa-2x mb-2"></i><p>No hay comunicados para mostrar.</p></div>
        @endforelse
        {{ $comunicados->links() }}
    </div></div>
@endsection

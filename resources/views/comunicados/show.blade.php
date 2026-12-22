@extends('layouts.app_system')

@section('content')
    <div class="content mensajeria"><div class="page-inner">
        @include('comunicados.navegacion')
        <article class="card"><div class="card-body" style="overflow-wrap: anywhere;">
            @include('forums.autor', ['autor' => $comunicado->autor, 'fecha' => $comunicado->publicado_at ?? $comunicado->updated_at])
            @if ($comunicado->destacado)<span class="badge badge-primary">Destacado</span>@endif
            @if (!$comunicado->publicado_at)<span class="badge badge-secondary">Borrador</span>@endif
            @if ($comunicado->archivado_at)<span class="badge badge-secondary">Archivado</span>@endif
            <h3 class="card-title mt-2">{{ $comunicado->titulo ?: 'Sin título' }}</h3>
            <p style="white-space: pre-wrap;">{{ $comunicado->contenido }}</p>
            @include('comunicados.adjuntos')
            @if ($colegio)
                <div class="d-flex flex-wrap">
                    @if (!$comunicado->archivado_at)<a class="btn btn-primary mr-2 mb-2" href="{{ route('comunicados.edit', $comunicado->id) }}">Editar</a>@endif
                    @if ($comunicado->publicado_at)
                        <form method="POST" action="{{ route('comunicados.archive', $comunicado->id) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="restaurar" value="{{ $comunicado->archivado_at ? 1 : 0 }}">
                            <button class="btn btn-secondary mb-2">{{ $comunicado->archivado_at ? 'Restaurar' : 'Archivar' }}</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('comunicados.discard', $comunicado->id) }}">
                            @csrf @method('DELETE')
                            <button class="btn btn-danger mb-2" onclick="return confirm('¿Eliminar este borrador?')">Eliminar borrador</button>
                        </form>
                    @endif
                </div>
            @endif
        </div></article>
        <div class="card"><div class="card-body">
            <h3 class="card-title">Comentarios</h3>
            @forelse ($comentarios as $comentario)
                <div class="border-bottom py-2" style="overflow-wrap: anywhere;">
                    @include('forums.autor', ['autor' => $comentario->autor, 'fecha' => $comentario->created_at])
                    <p style="white-space: pre-wrap;">{{ $comentario->contenido }}</p>
                </div>
            @empty
                <p class="text-muted">Todavía no hay comentarios.</p>
            @endforelse
            {{ $comentarios->links() }}
            @if ($comunicado->publicado_at && !$comunicado->archivado_at && $comunicado->comentarios_habilitados)
                <form method="POST" action="{{ route('comunicados.comment', $comunicado->id) }}">
                    @csrf
                    <div class="form-group"><label for="contenido">Tu comentario</label><textarea class="form-control" name="contenido" id="contenido" rows="3" maxlength="4000" required>{{ old('contenido') }}</textarea></div>
                    <button class="btn btn-primary">Comentar</button>
                </form>
            @else
                <p class="text-muted">Comentarios cerrados.</p>
            @endif
        </div></div>
    </div></div>
@endsection

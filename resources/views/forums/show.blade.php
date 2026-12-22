@extends('layouts.app_system')

@section('content')
    <div class="content">
        <div class="page-inner">
            <div class="d-flex flex-wrap justify-content-between align-items-start">
                <div>
                    <h4 class="page-title">{{ $forum->title }}</h4>
                    <p class="text-muted mb-1">Materia: {{ $forum->materia->nombre }}</p>
                    <p>{{ $forum->description }}</p>
                </div>
                <div class="mb-3">
                    @if ($forum->is_active)
                        <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#publicarForo">Publicar</button>
                    @endif
                    <a href="{{ route('forums.index') }}" class="btn btn-light">Volver</a>
                    @if (in_array(app(\App\Services\InstitutionContextService::class)->rolActivo(Auth::user()), ['Colegio', 'Docente'], true))
                        <a href="{{ route('forums.edit', $forum->id) }}" class="btn btn-warning">Editar</a>
                        <form method="POST" action="{{ route('forums.toggle_status', $forum->id) }}" class="d-inline">
                            @csrf
                            @method('PATCH')
                            <button class="btn btn-{{ $forum->is_active ? 'secondary' : 'success' }}">
                                {{ $forum->is_active ? 'Inhabilitar' : 'Habilitar' }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            @include('partials.mensajes')
            @if (!$forum->is_active)
                <div class="alert alert-warning">Este foro está inactivo y no admite nuevas publicaciones.</div>
            @else
                <div class="modal fade" id="publicarForo" tabindex="-1" role="dialog" aria-labelledby="tituloPublicar">
                    <div class="modal-dialog modal-dialog-centered" role="document">
                        <div class="modal-content">
                            <div class="modal-header"><h5 class="modal-title" id="tituloPublicar">Nueva publicación</h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button></div>
                            <div class="modal-body">
                                <form action="{{ route('forums.messages.store', $forum->id) }}" method="POST" enctype="multipart/form-data">
                                    @csrf
                                    <div class="form-group">
                                        <textarea name="body" class="form-control" rows="3" maxlength="5000" aria-label="Mensaje" placeholder="Escribí tu mensaje..." required>{{ old('body') }}</textarea>
                                    </div>
                                    <div class="form-group">
                                        <label>Adjuntos (hasta 5 MB por archivo)</label>
                                        <input type="file" name="attachments[]" class="form-control" multiple>
                                    </div>
                                    <button class="btn btn-primary">Publicar</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
            <div class="mt-4">
                @forelse ($forum->messages->sortByDesc('created_at') as $message)
                    <div class="card mb-3">
                        <div class="card-body">
                            @include('forums.autor', ['autor' => $message->user, 'fecha' => $message->created_at])
                            <p class="mt-2" style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $message->body }}</p>

                            @if ($message->attachments->isNotEmpty())
                                <div class="mb-2">
                                    @foreach ($message->attachments as $attachment)
                                        @if (in_array($attachment->mime_type, ['image/jpeg', 'image/png'], true) ||
                                            ((!$attachment->mime_type || $attachment->mime_type === 'application/octet-stream') &&
                                                in_array(strtolower(pathinfo($attachment->file_name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true)))
                                            <a class="d-inline-block mr-2 mb-2" style="max-width: 100%;" target="_blank" rel="noopener"
                                                href="{{ route('adjuntos.descargar', ['foro', $attachment->id, 'imagen' => 1]) }}" aria-label="Ampliar {{ $attachment->file_name }}">
                                                <img class="img-fluid rounded d-block" style="max-height: 320px; object-fit: contain;" loading="lazy"
                                                    src="{{ route('adjuntos.descargar', ['foro', $attachment->id, 'imagen' => 1]) }}" alt="{{ $attachment->file_name }}">
                                            </a>
                                        @else
                                            <a class="badge badge-info mr-1 mb-1 text-wrap" style="overflow-wrap: anywhere;" target="_blank" rel="noopener"
                                                href="{{ route('adjuntos.descargar', ['foro', $attachment->id]) }}">{{ $attachment->file_name }}</a>
                                        @endif
                                    @endforeach
                                </div>
                            @endif

                            <hr>
                            <h6>Comentarios</h6>
                            @forelse ($message->comments as $comment)
                                <div class="mb-3 p-3 bg-light rounded">
                                    @include('forums.autor', ['autor' => $comment->user, 'fecha' => $comment->created_at])
                                    <div style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $comment->body }}</div>
                                </div>
                            @empty
                                <small class="text-muted">Sin comentarios.</small>
                            @endforelse

                            @if ($forum->is_active)
                                <form action="{{ route('forums.comments.store', [$forum->id, $message->id]) }}" method="POST"
                                    class="mt-2">
                                    @csrf
                                    <div class="input-group">
                                        <input type="text" name="body" class="form-control" maxlength="1500"
                                            placeholder="Escribí un comentario" required>
                                        <div class="input-group-append">
                                            <button class="btn btn-outline-primary">Comentar</button>
                                        </div>
                                    </div>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="alert alert-info">Todavía no hay mensajes en este foro.</div>
                @endforelse
            </div>
        </div>
    </div>
@endsection

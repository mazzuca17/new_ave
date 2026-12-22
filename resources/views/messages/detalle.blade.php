<div class="container mensajeria"><div class="page-inner">
    <h2 class="page-title">Mensajería interna</h2>
    @include('messages.options')
    <div class="card"><div class="card-body">
        <h3 class="card-title mb-3" style="overflow-wrap: anywhere">{{ $mensaje->subject }}</h3>
        @include('forums.autor', ['autor' => $mensaje->sender, 'fecha' => $mensaje->created_at])
        <small class="text-muted d-block mb-2">{{ $mensaje->created_at->format('d/m/Y H:i') }}</small>
        @unless ($recibido)
            <div class="border rounded p-2 p-md-3 mt-3 mb-3">
                <h4 class="h6 font-weight-bold">Destinatarios</h4>
                <p class="text-muted mb-2">{{ $mensaje->recipients->where('is_read', true)->count() }} de {{ $mensaje->recipients->count() }} leyeron el mensaje</p>
                @foreach ($mensaje->recipients as $destino)
                    <div class="d-flex flex-wrap align-items-center border-top py-2">
                        @include('messages.avatar', ['usuario' => $destino->recipient])
                        <span class="mr-2" style="overflow-wrap: anywhere; min-width: 0">{{ $destino->recipient->name }} {{ $destino->recipient->last_name }}</span>
                        <span class="badge {{ $destino->is_read ? 'badge-success' : 'badge-secondary' }} mr-2">{{ $destino->is_read ? 'Leído' : 'Sin leer' }}</span>
                        @if ($destino->is_read && $destino->read_at)
                            <small class="text-muted">{{ \Carbon\Carbon::parse($destino->read_at)->format('d/m/Y H:i') }}</small>
                        @endif
                    </div>
                @endforeach
            </div>
        @else
            <span class="badge badge-success">Leído</span>
        @endunless
        <div class="border-top border-bottom py-3 my-3" style="white-space: pre-wrap; overflow-wrap: anywhere">{{ $mensaje->body }}</div>
        @include('messages.adjuntos')
        <div class="d-flex flex-wrap">
            <a class="btn btn-light mr-2 mb-2" href="{{ route($recibido ? 'mensajes.index' : 'mensajes.enviados') }}">Volver a la bandeja</a>
            <a class="btn btn-secondary mr-2 mb-2" href="{{ route('mensajes.forward', $mensaje->id) }}">Reenviar</a>
            @if ($recibido)
                <form method="POST" action="{{ route('mensajes.read', $mensaje->id) }}" class="mr-2 mb-2">
                    @csrf @method('PATCH')
                    <input type="hidden" name="is_read" value="0">
                    <button class="btn btn-light">Marcar sin leer</button>
                </form>
                <form method="POST" action="{{ route('mensajes.destroy', $mensaje->id) }}" class="mb-2">
                    @csrf @method('DELETE')
                    <button class="btn btn-danger" onclick="return confirm('¿Eliminar este mensaje de tu bandeja?')">Eliminar</button>
                </form>
            @endif
        </div>
        @if ($recibido)
            <hr class="mt-2 mb-3">
            <form method="POST" action="{{ route('mensajes.reply', $mensaje->id) }}" enctype="multipart/form-data">
                @csrf
                <div class="form-group">
                    <label for="body">Responder</label>
                    <textarea class="form-control" id="body" name="body" rows="5" maxlength="16000" required>{{ old('body') }}</textarea>
                </div>
                @include('messages.carga_adjuntos')
                <button class="btn btn-primary">Enviar respuesta</button>
            </form>
        @endif
    </div></div>
</div></div>

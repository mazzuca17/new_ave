@if ($mensaje->attachments->isNotEmpty())
    <div class="my-3">
        <h5>Adjuntos</h5>
        @foreach ($mensaje->attachments as $adjunto)
            <div class="mb-3" style="overflow-wrap: anywhere">
                @if (in_array($adjunto->mime_type, ['image/jpeg', 'image/png']) || preg_match('/\.(jpe?g|png)$/i', $adjunto->file_name))
                    <a href="{{ route('adjuntos.descargar', ['mensaje', $adjunto->id, 'imagen' => 1]) }}" target="_blank" rel="noopener">
                        <img class="img-fluid d-block rounded mb-2" style="max-height: 320px" src="{{ route('adjuntos.descargar', ['mensaje', $adjunto->id, 'imagen' => 1]) }}" alt="{{ $adjunto->file_name }}">
                    </a>
                @endif
                <a href="{{ route('adjuntos.descargar', ['mensaje', $adjunto->id]) }}"><i class="fas fa-paperclip"></i> {{ $adjunto->file_name }}</a>
            </div>
        @endforeach
    </div>
@endif

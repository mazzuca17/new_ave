@foreach ($comunicado->adjuntos as $adjunto)
    <div class="mb-3" style="overflow-wrap: anywhere;">
        @if (in_array($adjunto->mime_type, ['image/jpeg', 'image/png'], true))
            <img class="img-fluid rounded d-block mb-2" loading="lazy" src="{{ route('comunicados.attachment', [$comunicado->id, $adjunto->id, 'imagen' => 1]) }}" alt="{{ $adjunto->file_name }}">
        @endif
        <a href="{{ route('comunicados.attachment', [$comunicado->id, $adjunto->id]) }}"><i class="fas fa-paperclip"></i> {{ $adjunto->file_name }}</a>
        @if ($editar ?? false)
            <label class="ml-2"><input type="checkbox" name="quitar[]" value="{{ $adjunto->id }}"> Quitar adjunto</label>
        @endif
    </div>
@endforeach

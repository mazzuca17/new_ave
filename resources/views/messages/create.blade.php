@extends('layouts.app_system')

@section('content')
    <div class="container mensajeria"><div class="page-inner">
        <h2 class="page-title">Mensajería interna</h2>
        @include('messages.options')
        <div class="card"><div class="card-body">
            <h3 class="card-title">{{ $borrador ? 'Editar borrador' : ($original ? 'Reenviar mensaje' : 'Nuevo mensaje') }}</h3>
            <form method="POST" action="{{ route('mensajes.send') }}" enctype="multipart/form-data">
                @csrf
                @if ($borrador)<input type="hidden" name="draft_id" value="{{ $borrador->id }}">@endif
                @if ($original)<input type="hidden" name="forward_id" value="{{ $original->id }}">@endif
                @include('messages.destinatarios')
                <div class="form-group">
                    <label for="subject">Asunto</label>
                    <input class="form-control" id="subject" name="subject" maxlength="255" value="{{ old('subject', $borrador ? $borrador->subject : ($original ? mb_substr('RV: '.$original->subject, 0, 255) : '')) }}">
                </div>
                <div class="form-group">
                    <label for="message">Mensaje</label>
                    <textarea class="form-control" id="message" name="message" rows="9" maxlength="16000">{{ old('message', $borrador ? $borrador->body : ($original ? "\n\n".$original->body : '')) }}</textarea>
                </div>
                @if ($borrador)
                    @include('messages.adjuntos', ['mensaje' => $borrador])
                @endif
                @if ($original && $original->attachments->isNotEmpty())
                    <p>Se reenviarán {{ $original->attachments->count() }} adjuntos del mensaje original.</p>
                @endif
                @include('messages.carga_adjuntos')
                <div class="d-flex flex-wrap">
                    <button type="submit" class="btn btn-primary mr-2 mb-2">Enviar</button>
                    @if (\Illuminate\Support\Facades\Schema::hasColumn('emails', 'is_draft'))
                        <button type="submit" formaction="{{ route('mensajes.save_draft') }}" class="btn btn-secondary mr-2 mb-2">Guardar borrador</button>
                    @endif
                    <a class="btn btn-light mb-2" href="{{ route('mensajes.index') }}">Volver</a>
                </div>
            </form>
            @if ($borrador)
                <form method="POST" action="{{ route('mensajes.discard_draft', $borrador->id) }}" class="mt-2">
                    @csrf @method('DELETE')
                    <button class="btn btn-danger" onclick="return confirm('¿Eliminar este borrador?')">Eliminar borrador</button>
                </form>
            @endif
        </div></div>
    </div></div>
@endsection

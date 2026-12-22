@extends('layouts.app_system')

@section('content')
    <div class="content mensajeria"><div class="page-inner">
        @include('comunicados.navegacion', ['colegio' => true])
        <div class="card"><div class="card-body">
            <h3 class="card-title">{{ $comunicado ? 'Editar comunicado' : 'Nuevo comunicado' }}</h3>
            @php($accion = $comunicado ? route('comunicados.update', $comunicado->id) : route('comunicados.store'))
            <form method="POST" action="{{ $accion }}" enctype="multipart/form-data">
                @csrf
                @if ($comunicado)@method('PUT')@endif
                @include('messages.destinatarios', ['borrador' => null, 'seleccionInicial' => $comunicado->destinatarios ?? []])
                <div class="form-group">
                    <label for="titulo">Título</label>
                    <input class="form-control" id="titulo" name="titulo" maxlength="255" value="{{ old('titulo', $comunicado->titulo ?? '') }}">
                </div>
                <div class="form-group">
                    <label for="contenido">Contenido</label>
                    <textarea class="form-control" id="contenido" name="contenido" rows="8" maxlength="16000">{{ old('contenido', $comunicado->contenido ?? '') }}</textarea>
                </div>
                <div class="form-group">
                    <input type="hidden" name="destacado" value="0">
                    <label class="d-block"><input type="checkbox" name="destacado" value="1" {{ old('destacado', $comunicado->destacado ?? false) ? 'checked' : '' }}> Destacar en el muro</label>
                    <input type="hidden" name="comentarios_habilitados" value="0">
                    <label class="d-block"><input type="checkbox" name="comentarios_habilitados" value="1" {{ old('comentarios_habilitados', $comunicado->comentarios_habilitados ?? false) ? 'checked' : '' }}> Habilitar comentarios</label>
                </div>
                @if ($comunicado)@include('comunicados.adjuntos', ['editar' => true])@endif
                @include('messages.carga_adjuntos')
                <div class="d-flex flex-wrap">
                    <button class="btn btn-primary mr-2 mb-2" name="accion" value="publicar">{{ $comunicado && $comunicado->publicado_at ? 'Guardar cambios' : 'Publicar' }}</button>
                    @if (!$comunicado || !$comunicado->publicado_at)
                        <button class="btn btn-secondary mr-2 mb-2" name="accion" value="borrador" formaction="{{ $accion }}">Guardar borrador</button>
                    @endif
                    <a href="{{ route('comunicados.index') }}" class="btn btn-light mb-2">Volver</a>
                </div>
            </form>
        </div></div>
    </div></div>
@endsection

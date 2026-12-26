@extends('layouts.app_system')

@push('styles')
<style>
    #chat-institucional .chat-panel { height: min(72vh, 760px); min-height: 440px; }
    #chat-institucional .chat-lista, #chat-institucional .chat-historial { overflow-y: auto; min-height: 0; }
    #chat-institucional .chat-lista button { white-space: normal; text-align: left; border-radius: 0; background: white; }
    #chat-institucional .chat-lista button:hover, #chat-institucional .chat-lista button[aria-current="true"] { background: #f0f6ff; }
    #chat-institucional .chat-lista button[aria-current="true"] { box-shadow: inset 3px 0 #1572e8; }
    #chat-institucional .chat-resumen { min-width: 0; }
    #chat-institucional .chat-resumen, #chat-institucional #chat-nombre, #chat-institucional #chat-archivos { overflow-wrap: anywhere; }
    #chat-institucional #chat-archivos { min-width: 0; max-height: 4.5em; overflow-y: auto; }
    #chat-institucional .chat-avatar { flex: 0 0 42px; height: 42px; border-radius: 50%; display: grid; place-items: center; background: #e8eff9; color: #1572e8; font-weight: 700; }
    #chat-institucional .chat-burbuja { max-width: 85%; border-radius: 12px; background: white; padding: 10px 14px; box-shadow: 0 1px 3px #0001; overflow-wrap: anywhere; }
    #chat-institucional .chat-propio { background: #dcecff; margin-left: auto; }
    #chat-institucional .chat-texto { white-space: pre-wrap; }
    #chat-institucional .chat-imagen { display: block; max-width: 100%; max-height: 240px; border-radius: 6px; }
    #chat-institucional .chat-historial { background: #f4f6f9; overflow-anchor: none; }
    #chat-institucional .chat-historial > * { flex-shrink: 0; }
    #chat-institucional .chat-vacio { margin: auto; text-align: center; color: #656b75; }
    @media (max-width: 767.98px) {
        #chat-institucional .chat-panel { height: 73vh; min-height: 380px; }
        #chat-institucional .chat-detalle { display: none !important; }
        #chat-institucional.chat-abierto .chat-detalle { display: flex !important; }
        #chat-institucional.chat-abierto .chat-columna { display: none !important; }
    }
</style>
@endpush

@section('content')
<div class="content"><div class="page-inner" id="chat-institucional"
    data-url="{{ route('chat.index') }}" data-conversacion="{{ $conversacion }}"
    data-csrf="{{ csrf_token() }}" data-school="{{ session('institution_context.school_id') }}"
    data-role="{{ session('institution_context.role_id') }}" data-token="{{ session('institution_context.token') }}">
    <h4 class="page-title">Chat institucional</h4>
    <div class="alert alert-danger d-none" id="chat-error" role="alert"></div>
    <div class="card">
        <div class="row no-gutters">
            <section class="col-md-4 border-right d-flex flex-column chat-panel chat-columna" aria-label="Conversaciones">
                <div class="p-3 border-bottom">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">Conversaciones</h5>
                        <button class="btn btn-primary btn-sm" id="chat-nueva"><i class="fas fa-plus mr-1"></i><span>Nueva</span></button>
                    </div>
                    <input class="form-control" type="search" id="chat-buscar" maxlength="100" placeholder="Buscar nombre o mensaje" aria-label="Buscar conversaciones">
                </div>
                <div id="chat-lista" class="chat-lista flex-grow-1"></div>
            </section>
            <section class="col-md-8 d-flex flex-column chat-panel chat-detalle" aria-label="Mensajes">
                <div class="border-bottom p-3 d-flex align-items-center">
                    <button class="btn btn-link d-md-none mr-2" id="chat-volver" aria-label="Volver a conversaciones"><i class="fas fa-arrow-left"></i></button>
                    <div class="chat-avatar mr-2 d-none" id="chat-avatar"></div>
                    <div><strong id="chat-nombre">Mensajes</strong><div class="text-muted small" id="chat-rol"></div></div>
                </div>
                <div id="chat-historial" class="chat-historial flex-grow-1 d-flex flex-column p-3" aria-live="polite">
                    <p class="chat-vacio">Seleccioná una conversación o iniciá una nueva.</p>
                </div>
                <button type="button" class="btn btn-link btn-sm d-none" id="chat-recientes">Ver mensajes nuevos <i class="fas fa-arrow-down ml-1"></i></button>
                <form id="chat-formulario" class="p-3 border-top d-none">
                    <label class="sr-only" for="chat-contenido">Mensaje</label>
                    <textarea class="form-control mb-2" id="chat-contenido" name="contenido" maxlength="5000" rows="2" placeholder="Escribí un mensaje"></textarea>
                    <div class="d-none align-items-center mb-2" id="chat-seleccion">
                        <small class="text-muted flex-grow-1 mr-2" id="chat-archivos" aria-live="polite"></small>
                        <button class="btn btn-link btn-sm" type="button" id="chat-quitar" aria-label="Quitar adjuntos" title="Quitar adjuntos"><i class="fas fa-times"></i></button>
                    </div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between">
                        <label class="btn btn-outline-secondary btn-sm mb-0" for="chat-adjuntos"><i class="fas fa-paperclip"></i> Adjuntar</label>
                        <input type="file" name="adjuntos[]" id="chat-adjuntos" class="sr-only" multiple accept=".{{ implode(',.', $extensiones) }}">
                        <button class="btn btn-primary" id="chat-enviar" type="submit">Enviar <i class="fas fa-paper-plane ml-1"></i></button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div></div>

<script src="{{ asset('js/chat-institucional.js') }}" defer></script>
@endsection

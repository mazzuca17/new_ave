@extends('layouts.app_system')
@include('school.estilos-detalle-cierre')

@section('content')
<style>
    #listado-evaluaciones th { background-image: none !important; }
    #listado-evaluaciones th::before { display: none !important; }
    #listado-evaluaciones td:first-child, #contenido { overflow-wrap: anywhere; }
    #listado-evaluaciones td:first-child { min-width: 160px; }
    #listado-evaluaciones .btn-sm { margin: 2px; }
    #vista .modal-body { background: #f8f9fa; }
    #editor .modal-lg { max-width: 820px; }
    #editor .modal-content, #editor .modal-body { background: #fff; }
    #editor .modal-body { padding: 24px; }
    #editor .modal-header { padding: 16px 24px; }
    #editor h5 { font-size: 19px; font-weight: 600; color: #343a40; }
    #editor h6, #editor legend, #editor #resumen, #editor .titulo-opciones {
        font-size: 16px;
        font-weight: 700;
        color: #343a40;
    }
    #editor h6 { margin: 0 0 14px; }
    #editor h6:not(.mt-0) { margin-top: 10px; padding-top: 20px; border-top: 1px solid #e4e7eb; }
    #editor label { font-size: 14px !important; font-weight: 500; margin-bottom: 12px; min-width: 0; }
    #editor label .form-control { margin-top: 6px; }
    #editor .form-control { background-color: #fff; }
    #editor .form-control:not(.is-invalid), #editor .btn-light { border-color: #d9dde3; }
    #editor .btn-light { background: #fff; }
    #editor input[type="checkbox"], #editor input[type="radio"] { vertical-align: middle; margin-right: 4px; }
    #editor .nav-line, #editor .modal-footer { flex-shrink: 0; }
    #editor .nav-line .nav-link { position: relative; padding: 12px 4px; border-bottom: 2px solid transparent; }
    #editor .nav-line .nav-link.active { border-bottom-color: #1572e8; }
    #editor:has(#configuracion .invalid-feedback) [href="#configuracion"]::after,
    #editor:has(#edicion-preguntas .invalid-feedback) [href="#edicion-preguntas"]::after {
        content: "";
        position: absolute;
        top: 6px;
        left: 50%;
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #b54a54;
    }
    #editor .resumen-preguntas {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #fff;
        padding-bottom: 12px;
        border-bottom: 1px solid #e4e7eb;
    }
    #editor #previa > p:last-of-type { padding-bottom: 20px; border-bottom: 1px solid #e4e7eb; }
    #editor #previa fieldset p { font-weight: 600; }
    #editor .opcion { padding: .4rem; border: 1px solid transparent; }
    #editor .opcion:has(:checked) { border-color: #c4dfce; }
    #editor .opcion .form-control { min-width: 0; }
    #editor fieldset { min-width: 0; }
    #editor .modal-body:has(#edicion-preguntas.active) { scroll-padding-top: 90px; }
    #editor .acciones-pregunta .btn { margin: 2px; padding: .35rem .55rem; }
    #previa, #contenido { overflow-wrap: anywhere; white-space: pre-wrap; }
    #editor .modal-footer { padding: 12px 24px; }
    #editor .modal-footer > .btn:last-child { margin-right: 0; }
    #editor .btn-light:disabled { background: #fff; }
    #editor .modal-footer .btn { font-size: 14px; padding: .5rem .65rem; }
    @media (max-width: 575px) {
        #editor .modal-header { padding: 16px; }
        #editor .modal-footer { padding: 12px 16px; }
        #editor .nav-line .nav-link { font-size: 12px; padding: 12px 2px; }
        #editor .modal-body { padding: 16px; }
    }
    #editor .invalid-feedback { display: block; }
    @media (min-width: 992px) {
        #vista .modal-xl { max-width: min(1140px, 95%); }
    }
</style>
@php
    $estados = ['Borrador' => 'light border', 'Publicada' => 'success', 'Cerrada' => 'secondary', 'Archivada' => 'dark'];
@endphp
<div class="content">
    <div class="page-inner">
        <h4 class="page-title">Evaluaciones online</h4>
        @if(session('success'))
            <div class="alert alert-light border py-2" role="status">{{ session('success') }}</div>
        @endif
        @if($errors->any() && !old('editor_evaluacion'))
            <div class="alert alert-light border py-2" role="alert">
                <strong>Revisá la evaluación</strong>
                @foreach($errors->getMessages() as $campo => $mensajes)
                    @if(preg_match('/^preguntas\.(\d+)/', $campo, $coincidencia))
                        <div>Pregunta {{ $coincidencia[1] + 1 }}. {{ implode(' ', $mensajes) }}</div>
                    @else
                        <div>{{ implode(' ', $mensajes) }}</div>
                    @endif
                @endforeach
            </div>
        @endif
        <div class="card" id="listado-evaluaciones">
            <div class="card-body">
                <button class="btn btn-primary mb-3" data-toggle="modal" data-target="#editor" @if($contextos->isEmpty()) disabled @endif>Nueva evaluación</button>
                @if($contextos->isEmpty()) <p>Sin materias asignadas con períodos disponibles.</p> @endif
                <div class="form-row mb-3">
                    @foreach([6 => 'Ciclo', 7 => 'Curso', 8 => 'Materia', 9 => 'Período', 4 => 'Estado'] as $columna => $nombre)
                        <label class="col-6 col-md">
                            {{ $nombre }}
                            <select class="form-control" data-filtro-evaluacion="{{ $columna }}">
                                <option value="">Todos</option>
                                @foreach($columna === 4 ? array_keys($estados) : $contextos->pluck(['ciclo', 'curso', 'materia', 'periodo'][$columna - 6])->unique()->sort() as $valor)
                                    <option>{{ $valor }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
                <div class="table-responsive">
                    <table id="evaluaciones-online" class="table table-sm table-striped" style="width:100%">
                        <thead><tr><th>Título</th><th>Materia y curso</th><th>Período</th><th>Cierre</th><th>Estado</th><th>Acciones</th><th>Ciclo</th><th>Curso</th><th>Materia</th><th>Período</th></tr></thead>
                        <tbody>
                        @foreach($evaluaciones as $fila)
                            <tr>
                                <td>{{ $fila->contenido->titulo }}</td>
                                <td>{{ $fila->contexto->materia }} · {{ $fila->contexto->curso }}</td>
                                <td>{{ $fila->contexto->periodo }}</td>
                                <td data-order="{{ $fila->contenido->cierre }}">{{ $fila->contenido->cierre ? date('d/m/Y H:i', strtotime($fila->contenido->cierre)) : 'Sin fecha' }}</td>
                                <td><span class="badge badge-{{ $estados[$fila->estado] }}">{{ $fila->estado }}</span></td>
                                <td>
                                    <button class="btn btn-sm btn-light" data-toggle="modal" data-target="#vista" data-id="{{ $fila->id }}">Previsualizar</button>
                                    @if($fila->estado === 'Borrador')
                                        <button class="btn btn-sm btn-secondary" data-toggle="modal" data-target="#editor" data-id="{{ $fila->id }}">Editar</button>
                                    @endif
                                    @foreach(['Borrador' => ['Publicada' => 'Publicar', 'Archivada' => 'Archivar'], 'Publicada' => ['Cerrada' => 'Cerrar'], 'Cerrada' => ['Archivada' => 'Archivar']][$fila->estado] ?? [] as $estado => $accion)
                                        <form method="post" class="d-inline" data-titulo="{{ $fila->contenido->titulo }}" action="{{ route('docente.evaluaciones-online.estado', $fila->id) }}">
                                            @csrf
                                            <input type="hidden" name="version" value="{{ $fila->version }}">
                                            <button class="btn btn-sm {{ $estado === 'Publicada' ? 'btn-primary' : 'btn-outline-danger' }}" type="button" name="estado" value="{{ $estado }}">{{ $accion }}</button>
                                        </form>
                                    @endforeach
                                </td>
                                <td>{{ $fila->contexto->ciclo }}</td>
                                <td>{{ $fila->contexto->curso }}</td>
                                <td>{{ $fila->contexto->materia }}</td>
                                <td>{{ $fila->contexto->periodo }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade detalle-cierre" id="editor" tabindex="-1" aria-labelledby="titulo-editor">
    <div class="modal-dialog modal-lg">
        <form novalidate class="modal-content" method="post" action="{{ route('docente.evaluaciones-online.guardar') }}">
            @csrf
            <input type="hidden" name="id"><input type="hidden" name="version">
            <input type="hidden" name="editor_evaluacion" value="1">
            <input type="hidden" name="cuestionario">
            <input type="hidden" name="materia_ciclo"><input type="hidden" name="periodo">
            <div class="modal-header"><h5 class="modal-title" id="titulo-editor">Evaluación de opción múltiple</h5></div>
            <nav class="nav nav-line nav-fill" role="tablist" aria-label="Editor de evaluación">
                <a class="nav-item nav-link active" data-toggle="tab" href="#configuracion" role="tab" aria-selected="true">Configuración</a>
                <a class="nav-item nav-link" data-toggle="tab" href="#edicion-preguntas" role="tab" aria-selected="false">Preguntas</a>
                <a class="nav-item nav-link" data-toggle="tab" href="#previa" role="tab" aria-selected="false">Previsualización</a>
            </nav>
            <div class="modal-body tab-content">
                <section class="tab-pane active" id="configuracion" role="tabpanel">
                <div id="errores-editor" role="alert"></div>
                <h6 class="mt-0">Información general</h6>
                <label class="w-100">Materia, curso y período
                    <select id="asignacion" class="form-control" required>
                        @foreach($contextos as $clave => $contexto)
                            <option value="{{ $clave }}">{{ $contexto->materia }} · {{ $contexto->curso }} · {{ $contexto->ciclo }} · {{ $contexto->periodo }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="w-100">Título<input class="form-control" name="titulo" maxlength="120" required></label>
                <label class="w-100">Instrucciones<textarea class="form-control" name="instrucciones" maxlength="5000"></textarea></label>
                <h6>Disponibilidad y duración</h6>
                <div class="form-row">
                    <label class="col-md-4">Apertura<input class="form-control" type="datetime-local" name="apertura"></label>
                    <label class="col-md-4">Cierre<input class="form-control" type="datetime-local" name="cierre"></label>
                    <label class="col-md-4">Duración en minutos<input class="form-control" type="number" min="1" max="525600" name="duracion" placeholder="Sin límite"></label>
                </div>
                <h6>Configuración de intentos</h6>
                <label>Intentos permitidos<input class="form-control" type="number" name="intentos" min="1" max="100" required value="1"></label>
                <h6>Presentación de la evaluación</h6>
                <div class="form-row">
                    @foreach(['mezclar_preguntas' => 'Mezclar preguntas', 'mezclar_opciones' => 'Mezclar opciones'] as $campo => $texto)
                        <label class="col-sm-6"><input type="hidden" name="{{ $campo }}" value="0"><input type="checkbox" name="{{ $campo }}" value="1"> {{ $texto }}</label>
                    @endforeach
                </div>
                <h6>Visibilidad de resultados</h6>
                <div class="form-row">
                    @foreach(['resultados' => 'Mostrar resultados al finalizar', 'correctas' => 'Mostrar respuestas correctas al finalizar'] as $campo => $texto)
                        <label class="col-sm-6"><input type="hidden" name="{{ $campo }}" value="0"><input type="checkbox" name="{{ $campo }}" value="1"> {{ $texto }}</label>
                    @endforeach
                </div>
                </section>
                <section class="tab-pane" id="edicion-preguntas" role="tabpanel">
                <div class="resumen-preguntas d-flex flex-wrap align-items-center justify-content-between mb-2">
                    <strong id="resumen"></strong>
                    <button type="button" class="btn btn-sm btn-secondary agregar">Agregar pregunta</button>
                </div>
                <p class="text-muted">Marcá una opción correcta por pregunta. Al publicar se bloquea la edición.</p>
                <div id="preguntas"></div>
                <button type="button" class="btn btn-sm btn-secondary" id="agregar">Agregar pregunta</button>
                </section>
                <section class="tab-pane" id="previa" role="tabpanel"></section>
            </div>
            <div class="modal-footer">
                <div id="confirmacion-editor" class="w-100 text-right" hidden>
                    <p class="text-left mb-2" role="alert"></p>
                    <button type="button" class="btn btn-light volver">Volver</button>
                    <button type="button" class="btn btn-outline-danger aceptar"></button>
                </div>
                <button type="button" class="btn btn-light" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar borrador</button>
            </div>
        </form>
    </div>
</div>
<div class="modal fade detalle-cierre" id="vista" tabindex="-1" aria-labelledby="titulo-vista">
    <div class="modal-dialog modal-lg modal-xl"><div class="modal-content">
        <div class="modal-header"><h5 id="titulo-vista">Previsualización</h5></div>
        <div class="modal-body">
            <label>Versión <select class="form-control" id="versiones"></select></label>
            <div id="contenido" style="white-space:pre-wrap"></div>
        </div>
        <div class="modal-footer"><button class="btn btn-light" data-dismiss="modal">Volver</button></div>
    </div></div>
</div>
<div class="modal fade detalle-cierre" id="confirmacion" tabindex="-1" aria-labelledby="titulo-confirmacion">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><h5 id="titulo-confirmacion"></h5></div>
        <div class="modal-body">
            <strong id="evaluacion-confirmada"></strong>
            <p class="mt-2 mb-0"></p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-light" data-dismiss="modal">Cancelar</button>
            <button type="button" class="btn btn-primary" id="confirmar"></button>
        </div>
    </div></div>
</div>
<template id="pregunta">
    <fieldset class="border rounded p-3 mb-3 bg-white">
        <legend class="h6 w-auto px-2"></legend>
        <div class="acciones-pregunta d-flex flex-wrap mb-2">
            <button type="button" class="btn btn-sm btn-light contraer" aria-expanded="true">Contraer</button>
            <button type="button" class="btn btn-sm btn-light subir">Subir</button>
            <button type="button" class="btn btn-sm btn-light bajar">Bajar</button>
            <button type="button" class="btn btn-sm btn-light duplicar">Duplicar</button>
            <button type="button" class="btn btn-sm btn-outline-danger quitar">Quitar pregunta</button>
        </div>
        <div class="detalle-pregunta">
        <label class="w-100">Enunciado<textarea class="form-control" maxlength="2000"></textarea></label>
        <label>Puntaje<input class="form-control" type="number" min=".01" max="9999.99" step=".01"></label>
        <div class="titulo-opciones mb-2">Respuesta correcta</div>
        <div class="opciones"></div>
        <button type="button" class="btn btn-sm btn-light agregar-opcion">Agregar opción</button>
        </div>
    </fieldset>
</template>
<template id="opcion">
    <div class="opcion d-flex align-items-center rounded mb-1">
        <input type="radio" aria-label="Respuesta correcta">
        <strong class="letra ml-2"></strong>
        <input class="form-control mx-2" aria-label="Opción" maxlength="1000">
        <button type="button" class="btn btn-sm btn-outline-danger quitar" aria-label="Quitar opción">×</button>
    </div>
</template>
@endsection

@push('scripts')
<script>const borrador = @json(old('editor_evaluacion') ? old() : null);
const erroresEvaluacion = @json($errors->getMessages());
const evaluacionesOnline = @json($evaluaciones->pluck('versiones', 'id'));</script>
<script src="{{ asset('js/listados-calificaciones.js') }}?v={{ filemtime(public_path('js/listados-calificaciones.js')) }}"></script>
<script src="{{ asset('js/evaluaciones-online.js') }}?v={{ filemtime(public_path('js/evaluaciones-online.js')) }}"></script>
@endpush
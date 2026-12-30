@extends('layouts.app_system')
@include('school.estilos-detalle-cierre')

@section('content')
@php
    $prefijo = $colegio ? 'school.anuales.' : 'docente.anuales.';
    $etiquetas = ['aprobado'=>'Aprobado','no_aprobado'=>'No aprobado','pendiente'=>'Pendiente','en_recuperacion'=>'En recuperación','no_evaluable'=>'No evaluable'];
    $situaciones = ['aprobado'=>'success', 'no_aprobado'=>'danger', 'pendiente'=>'secondary', 'en_recuperacion'=>'warning', 'no_evaluable'=>'secondary'];
@endphp
<div class="content">
    <div class="page-inner">
        <h4 class="page-title">Recuperatorios y resultados anuales</h4>
        @include('school.mensajes-cierres')
        <div class="card bg-white">
            <div class="card-body">
                @if($colegio)
                    <button class="btn btn-primary mb-3" data-toggle="modal" data-target="#reglas">Configuración institucional</button>
                    @include('school.reglas-anuales')
                @endif
                <div class="form-row my-3">
                    <label class="col-md-4">Estado
                    <select class="form-control" data-filtro-cierre="3">
                        <option value="">Todos</option>
                        @foreach(['Abierto','Cerrado','Reabierto'] as $estado)
                            <option>{{ $estado }}</option>
                        @endforeach
                    </select>
                    </label>
                </div>
                <table id="anuales" class="table table-striped table-hover w-100">
                    <thead><tr><th>Ciclo</th><th>Curso</th><th>Materia</th><th>Estado</th><th>Acción</th></tr></thead>
                    <tbody>
                        @foreach($listado as $item)
                            <tr>
                                <td>{{ $item->ciclo }}</td><td>{{ $item->curso }}</td><td>{{ $item->materia }}</td>
                                <td><span class="badge badge-{{ ['Abierto'=>'success','Cerrado'=>'secondary','Reabierto'=>'warning'][$item->estado] }}">{{ $item->estado }}</span></td>
                                <td><a class="btn btn-primary btn-sm" href="{{ route($prefijo.'index', ['materia_ciclo'=>$item->materia_ciclo]) }}">Consultar</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @if($detalle)
            @php
                $contexto = $detalle['contexto'];
                $resumen = $detalle['resumen'];
                $filas = $resumen['filas'];
                $vigentes = $resumen['reglas'];
                $acciones = $detalle['cerrado'] ? ($colegio ? ['reapertura'=>'Reabrir'] : []) :
                    ($resumen['errores'] || !$filas ? [] : ['recuperar'=>'Recuperatorios','determinar'=>'Determinar resultados','cierre'=>'Cerrar año']);
            @endphp
            @php
                $fecha = fn ($valor) => $valor ? \Illuminate\Support\Carbon::parse($valor)->format('d/m/Y') : 'Sin límite';
                $nota = function ($valor, $escala, $reglas) {
                    if ($valor === null) return '—';
                    if (!empty($escala['conceptos'])) {
                        return collect($escala['conceptos'])->firstWhere('valor', $valor)['label'] ?? $valor;
                    }
                    return is_numeric($valor) ? number_format($valor, $reglas['decimales'], ',', '') : $valor;
                };
                $criterios = ['mayor'=>'Mayor nota','ultima'=>'Última nota','promedio'=>'Promedio','minima'=>'Mínima de aprobación'];
                $estado = $listado->firstWhere('materia_ciclo', $contexto->materia_ciclo)->estado;
            @endphp
            <div class="modal fade detalle-cierre" id="resultados" tabindex="-1" aria-labelledby="titulo-anual">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content bg-white">
                        <div class="modal-header">
                            <h5 id="titulo-anual" class="modal-title">{{ $contexto->materia }} · {{ $contexto->curso }} · {{ $contexto->ciclo }}</h5>
                            <button class="close" data-dismiss="modal" aria-label="Cerrar">×</button>
                        </div>
                        <div class="modal-body" tabindex="0">
                            <section data-panel="alumnos">
                                <p class="my-2"><span class="badge badge-{{ $detalle['cerrado'] ? 'secondary' : 'success' }}">{{ $estado }}</span>
                                    · {{ $criterios[$vigentes['criterio']] }} · Intentos por objetivo {{ $vigentes['intentos'] }}
                                    · Desde {{ $fecha($vigentes['inicio']) }} hasta {{ $fecha($vigentes['limite']) }}
                                </p>
                                @foreach($resumen['errores'] as $error)
                                    <div class="alert alert-warning">{{ $error }}</div>
                                @endforeach
                                @foreach($acciones as $accion => $titulo)
                                    <button class="btn btn-primary btn-sm mb-2" data-operacion="{{ $accion }}">{{ $titulo }}</button>
                                @endforeach
                                <button class="btn btn-secondary btn-sm mb-2" data-operacion="historial">Historial</button>
                                @include('school.exportar-calificaciones', [
                                    'ruta' => $prefijo.'exportar',
                                    'parametros' => ['materia_ciclo' => $contexto->materia_ciclo]
                                ])
                                <table class="table table-sm table-hover">
                                    <thead><tr><th>Alumno</th><th>Resultado</th><th>Situación</th><th>Acciones</th></tr></thead>
                                    <tbody>
                                        @forelse($filas as $id => $fila)
                                            <tr>
                                                <td>{{ $fila['nombre'] }}</td>
                                                <td>{{ $nota($fila['valor'], $resumen['escala'], $vigentes) }}</td>
                                                <td><span class="badge badge-{{ $situaciones[$fila['situacion']] }}">{{ $etiquetas[$fila['situacion']] }}</span></td>
                                                <td><button class="btn btn-sm btn-primary" data-ver="alumno-{{ $id }}">Detalle</button></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="4">Sin alumnos para mostrar.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </section>
                            @foreach($filas as $id => $fila)
                                <section data-panel="alumno-{{ $id }}" hidden>
                                    <h5 class="mt-3">{{ $fila['nombre'] }}</h5>
                                    <p>{{ $fila['mensaje'] }} {{ $fila['justificacion'] }}</p>
                                    @if(isset($acciones['recuperar']))
                                        <button class="btn btn-sm btn-primary mb-2" data-operacion="recuperar" data-alumno="{{ $id }}">Registrar recuperatorio</button>
                                        <button class="btn btn-sm btn-primary mb-2" data-operacion="determinar" data-alumno="{{ $id }}">Editar resultado</button>
                                    @endif
                                    <table class="table table-sm">
                                        <thead><tr><th>Objetivo</th><th>Original</th><th>Recuperatorio</th><th>Resultante</th><th>Intentos</th></tr></thead>
                                        <tbody>
                                            @foreach($fila['objetivos'] as $objetivo)
                                                <tr>
                                                    <td>{{ $objetivo['nombre'] }}</td>
                                                    <td>{{ $nota($objetivo['original'], $objetivo['escala'], $vigentes) }}</td>
                                                    <td>{{ $objetivo['pendiente'] ? 'Pendiente' : $nota($objetivo['recuperatorio'], $objetivo['escala'], $vigentes) }}</td>
                                                    <td>{{ $nota($objetivo['valor'], $objetivo['escala'], $vigentes) }}</td>
                                                    <td>{{ $objetivo['cantidad'] }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </section>
                            @endforeach
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-secondary" data-ver="alumnos" hidden>Volver a alumnos</button>
                            <button class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
                        </div>
                    </div>
                </div>
            </div>
            @include('school.historial-anual')
            @foreach($acciones as $accion => $titulo)
                @include('school.operacion-anual')
            @endforeach
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/listados-calificaciones.js') }}?v={{ filemtime(public_path('js/listados-calificaciones.js')) }}"></script>
<script>
    $(function () {
        const resultados = $('#resultados');
        const cuerpo = resultados.find('.modal-body');
        resultados.on('click', '[data-ver]', function () {
            const panel = this.dataset.ver;
            cuerpo.find('[data-panel]').prop('hidden', true);
            cuerpo.find('[data-panel="' + panel + '"]').prop('hidden', false);
            resultados.find('.modal-footer [data-ver]').prop('hidden', panel === 'alumnos');
            cuerpo.scrollTop(0).scrollLeft(0).focus();
        });

        $('[data-seleccionar-alumno]').on('change', function () {
            $(this).closest('tr').find('fieldset').prop('disabled', !this.checked);
        });
        resultados.on('click', '[data-operacion]', function () {
            const destino = $('#' + this.dataset.operacion);
            const alumno = this.dataset.alumno;
            destino.find('[data-seleccionar-alumno]').each(function () {
                const seleccionado = this.dataset.seleccionarAlumno === alumno;
                $(this).closest('tr').prop('hidden', Boolean(alumno) && !seleccionado);
                $(this).prop('checked', seleccionado).trigger('change');
            });
            resultados.one('hidden.bs.modal', function () {
                destino.one('hidden.bs.modal', function () {
                    resultados.modal('show');
                }).modal('show');
            }).modal('hide');
        });
        resultados.modal('show');
    });
</script>
@endpush

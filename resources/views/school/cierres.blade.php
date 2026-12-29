@extends('layouts.app_system')

@push('styles')
<style>
    .detalle-cierre .modal-content {
        max-height: 85vh;
        max-height: 85dvh;
    }
    .detalle-cierre .modal-header,
    .detalle-cierre .modal-footer {
        flex-shrink: 0;
        padding: .65rem 1rem;
    }
    .detalle-cierre .modal-body {
        min-height: 0;
        padding-top: 0;
        overflow-y: auto;
        overflow-wrap: anywhere;
    }
    .detalle-cierre .table-responsive { overflow: visible; }
    .detalle-cierre .table td,
    .detalle-cierre .table th {
        height: auto;
        padding: .4rem .5rem !important;
    }
    .detalle-cierre .table th {
        position: sticky;
        white-space: nowrap;
        top: 0;
        z-index: 1;
        background: #f5f5f5;
    }
    .detalle-cierre .badge { white-space: normal; }
    @media (max-width: 575.98px) {
        .detalle-cierre .modal-body { padding: 0 .5rem .5rem; }
        .detalle-cierre .table td,
        .detalle-cierre .table th {
            font-size: 13px;
            padding: .3rem .2rem !important;
        }
    }
</style>
@endpush

@section('content')
<div class="content">
    <div class="page-inner">
        <h4 class="page-title">Cierres de calificaciones</h4>
        @include('school.mensajes-cierres')
        <div class="card bg-white">
            <div class="card-body">
                @if($periodos->isEmpty())
                    <p class="text-muted">Sin períodos con materias vinculadas en ciclos activos.</p>
                @else
                    <form method="get" class="form-row align-items-end mb-3">
                        <div class="col-md-5">
                            <label for="periodo">Período</label>
                            <select id="periodo" name="periodo" class="form-control">
                                @foreach($periodos as $opcion)
                                    <option value="{{ $opcion->periodo_id }}" {{ $periodo == $opcion ? 'selected' : '' }}>{{ $opcion->ciclo }} · {{ $opcion->periodo }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-auto mt-2"><button class="btn btn-primary">Consultar</button></div>
                    </form>
                @endif
                @if($periodo)
                    <p>Plazo de carga · {{ $periodo->inicio_carga ?? 'Sin inicio definido' }} a {{ $periodo->limite_carga ?? 'cierre manual' }}
                        · Política {{ $periodo->politica }} · {{ $periodo->permitir_pendientes ? 'Admite pendientes' : 'Exige resultados resueltos' }}
                        @if($periodo->cerrado_at) · Cierre general {{ $periodo->cerrado_at }} @endif
                    </p>
                    @if(!$periodo->cerrado_at)
                        <button class="btn btn-outline-primary mb-2" data-toggle="modal" data-target="#configurar">Configurar plazos y cierre</button>
                    @endif
                    <button class="btn btn-primary mb-2" data-toggle="modal" data-target="#general">Cierre general</button>
                    <div class="form-row my-3">
                        @foreach([1 => 'Curso', 5 => 'Estado'] as $columna => $titulo)
                            <div class="col-md-4">
                                <label for="filtro{{ $columna }}">{{ $titulo }}</label>
                                <select id="filtro{{ $columna }}" class="form-control" data-filtro-cierre="{{ $columna }}">
                                    <option value="">Todos</option>
                                    @foreach($filas->pluck($columna === 1 ? 'curso' : 'estado.nombre')->unique() as $valor)
                                        <option>{{ $valor }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </div>
                    <table class="table bg-white" id="cierres" style="width:100%">
                        <thead><tr><th>Materia</th><th>Curso</th><th>Docentes</th><th>Resueltos</th><th>Límite</th><th>Estado</th><th>Acciones</th></tr></thead>
                        <tbody>
                        @foreach($filas as $fila)
                            <tr>
                                <td>{{ $fila->materia }}</td>
                                <td>{{ $fila->curso }}</td>
                                <td>{{ $fila->docentes ?: 'Sin asignar' }}</td>
                                <td>{{ $fila->resumen['resueltos'] }} / {{ $fila->resumen['total'] }}</td>
                                <td>{{ $fila->estado->limite ?? 'Sin fecha' }}</td>
                                <td><span class="badge badge-{{ $fila->estado->cerrado ? 'secondary' : ($fila->estado->vencido && !$fila->estado->reabierto ? 'warning' : 'success') }}">{{ $fila->estado->nombre }}</span></td>
                                <td><button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#detalle{{ $fila->materia_ciclo }}">{{ $fila->estado->solicitud ? 'Revisar prórroga' : 'Detalle' }}</button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
        @if($periodo)
            @foreach(['configurar' => 'Plazos y condiciones de cierre', 'general' => 'Cierre general'] as $accion => $titulo)
                <div class="modal fade" id="{{ $accion }}" tabindex="-1">
                    <div class="modal-dialog">
                        <form method="post" class="modal-content bg-white" action="{{ route('school.cierres.'.$accion) }}">
                            @csrf
                            <input type="hidden" name="periodo" value="{{ $periodo->periodo_id }}">
                            <div class="modal-header"><h5>{{ $titulo }} · {{ $periodo->periodo }}</h5></div>
                            <div class="modal-body">
                                @if($accion === 'configurar')
                                    <label class="d-block">Inicio de carga<input class="form-control" type="date" name="inicio_carga" value="{{ $periodo->inicio_carga }}"></label>
                                    <label class="d-block">Límite de carga<input class="form-control" type="date" name="limite_carga" value="{{ $periodo->limite_carga }}"></label>
                                    <label class="d-block">Política
                                        <select class="form-control" name="politica">
                                            @foreach(['flexible' => 'Flexible · admite carga tardía', 'estricta' => 'Estricta · bloquea fuera de plazo', 'excepciones' => 'Con excepciones · permite pedir prórroga'] as $clave => $texto)
                                                <option value="{{ $clave }}" {{ $periodo->politica === $clave ? 'selected' : '' }}>{{ $texto }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="d-block">Condiciones de cierre
                                        <select class="form-control" name="permitir_pendientes">
                                            <option value="0">Exigir resultados y reglas resueltos</option>
                                            <option value="1" {{ $periodo->permitir_pendientes ? 'selected' : '' }}>Admitir pendientes, incluso sin evaluaciones</option>
                                        </select>
                                    </label>
                                @else
                                    <p>Se conservarán las versiones de los cierres docentes de las {{ $filas->count() }} materias.</p>
                                    @foreach($filas as $fila)
                                        @if(!$fila->estado->version)
                                            <p class="text-warning">Falta cerrar {{ $fila->materia }} · {{ $fila->curso }}</p>
                                        @endif
                                    @endforeach
                                @endif
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                                <button class="btn btn-primary">{{ $accion === 'general' ? 'Confirmar cierre general' : 'Guardar' }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endforeach
            @foreach($filas as $fila)
                <div class="modal fade detalle-cierre" id="detalle{{ $fila->materia_ciclo }}" tabindex="-1" role="dialog" aria-labelledby="tituloDetalle{{ $fila->materia_ciclo }}">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content bg-white">
                            <div class="modal-header">
                                <h5 class="modal-title" id="tituloDetalle{{ $fila->materia_ciclo }}">{{ $fila->materia }} · {{ $fila->curso }} · {{ $fila->periodo }}</h5>
                                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                            </div>
                            <div class="modal-body" tabindex="0">
                                @include('school.resumen-calificaciones', ['resumen' => $fila->resumen])
                                @if($fila->estado->version || ($fila->estado->solicitud && $fila->politica === 'excepciones' && !$fila->estado->cerrado))
                                    <form method="post" action="{{ route($fila->estado->version ? 'school.cierres.reapertura' : 'school.cierres.resolver') }}">
                                        @csrf
                                        <input type="hidden" name="periodo" value="{{ $fila->periodo_id }}">
                                        <input type="hidden" name="materia_ciclo" value="{{ $fila->materia_ciclo }}">
                                        @if(!$fila->estado->version)
                                            <input type="hidden" name="solicitud_id" value="{{ $fila->estado->solicitud->id }}">
                                            <p>Solicitud de prórroga · {{ $fila->estado->solicitud->motivo }}</p>
                                            <label>Nueva fecha límite para aprobar<input class="form-control" type="date" name="fecha_limite"></label>
                                        @endif
                                        <label class="d-block">Justificación<textarea class="form-control" name="motivo" required maxlength="500"></textarea></label>
                                        @if($fila->estado->version)
                                            <button class="btn btn-warning">Reabrir esta materia</button>
                                        @else
                                            <button class="btn btn-primary" name="decision" value="aprobacion">Aprobar</button>
                                            <button class="btn btn-danger" name="decision" value="rechazo">Rechazar</button>
                                        @endif
                                    </form>
                                @endif
                                @foreach($fila->historial as $operacion)
                                    <details class="mt-3">
                                        <summary>{{ $operacion->created_at }} · {{ ucfirst($operacion->accion) }} · {{ $operacion->name ?? 'Sistema' }}</summary>
                                        <p>{{ $operacion->motivo }} {{ $operacion->fecha_limite }}</p>
                                        @if($operacion->accion === 'cierre')
                                            @include('school.resumen-calificaciones', ['resumen' => json_decode($operacion->datos, true)])
                                        @endif
                                    </details>
                                @endforeach
                            </div>
                            <div class="modal-footer"><button class="btn btn-secondary" data-dismiss="modal">Cerrar</button></div>
                        </div>
                    </div>
                </div>
            @endforeach
        @endif
    </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/listados-calificaciones.js') }}?v={{ filemtime(public_path('js/listados-calificaciones.js')) }}"></script>
@endpush

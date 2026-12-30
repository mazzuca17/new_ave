@extends('layouts.app_system')

@push('styles')
<style>
    #planilla { overflow: auto; max-height: 65vh; }
    #planilla th { background: #f5f5f5; position: sticky; left: 0; z-index: 1; }
    #planilla thead th { top: 0; left: auto; z-index: 2; }
    #planilla thead th:first-child { left: 0; z-index: 3; }
    #planilla th, #planilla td { min-width: 145px; padding: .25rem !important; }
    #planilla .modificada { background: #fff3cd; }
    #planilla .is-invalid { background-color: #f8d7da; }
    #planilla .seleccionada { outline: 2px solid #1572e8; }
    #planilla .table tbody td, #planilla .table tbody th { height: 42px; vertical-align: middle; }
    #planilla .table thead th { height: auto; }
    #planilla .btn { padding: .2rem .5rem; }
    #planilla .form-control { height: 32px; padding: .2rem .35rem; font-size: 14px; }
    #planilla .estado, #planilla .valor { flex-shrink: 0; }
    #planilla .estado { width: 122px; }
    #planilla .modificada .form-control:not(.is-invalid) { background-color: #fff3cd; }
    #planilla .valor { width: 68px; }
    #planilla select.valor { width: 150px; }
    #planilla .justificacion { margin-top: .25rem; }
    #planilla .promedio { font-weight: 600; }
    #resumen .badge, #planilla .badge { background: #f1f3f5; color: #495057 !important; }
    #resumen .badge-danger, #planilla .badge-danger { background: #f9ecec; color: #8a3434 !important; }
    #resumen .badge-warning, #planilla .badge-warning { background: #faf5e8; color: #765c23 !important; }
    #resumen .badge { margin: .2rem .35rem .2rem 0; padding: .45rem .65rem; }
    #detalle .table td, #detalle .table th { height: auto; padding: .55rem !important; }
    #detalle .modal-body { max-height: 75vh; overflow-y: auto; }
    @media (max-width: 576px) {
        #planilla td .d-flex:has(select.valor) { flex-direction: column; gap: .2rem; }
        #planilla select.valor { width: 185px; }
        #detalle .table td, #detalle .table th { font-size: 13px; padding: .3rem .2rem !important; overflow-wrap: normal; }
        #detalle .table td:first-child { overflow-wrap: anywhere; }
        #planilla th:first-child { min-width: 112px; max-width: 112px; overflow-wrap: anywhere; }
    }
</style>
@endpush

@section('content')
<div class="content">
    <div class="page-inner">
        <a class="btn btn-primary btn-sm float-right" href="{{ route('docente.anuales.index') }}">Resultados anuales</a>
        <h4 class="page-title mb-4">Calificaciones</h4>
        <div class="card">
            <div class="card-body">
                @if($contextos->isEmpty())
                    <p class="mb-0">No hay materias asignadas con períodos disponibles en el ciclo activo.</p>
                @else
                    <form id="contexto" class="form-row align-items-end" method="get">
                        @foreach(['ciclo_id' => 'Ciclo lectivo', 'curso_id' => 'Curso', 'materia_ciclo' => 'Materia', 'periodo_id' => 'Período'] as $campo => $titulo)
                            <div class="col-6 col-lg form-group">
                                <label for="{{ $campo }}">{{ $titulo }}</label>
                                <select class="form-control" id="{{ $campo }}" @if($campo === 'materia_ciclo') name="materia_ciclo" @elseif($campo === 'periodo_id') name="periodo" @endif required></select>
                            </div>
                        @endforeach
                        <div class="col-lg-auto form-group"><button class="btn btn-primary">Consultar</button></div>
                    </form>
                @endif
            </div>
        </div>
        @if($contexto)
            <div class="card">
                <div class="card-body">
                    <h5>{{ $contexto->materia }} · {{ $contexto->curso }} · {{ $contexto->periodo }}</h5>
                    @if($escala)
                        <p>{{ $escala['nombre'] }} ·
                            @if($escala['conceptos'])
                                @foreach($escala['conceptos'] as $concepto)
                                    {{ $concepto['valor'] }} ({{ $concepto['label'] }}){{ $loop->last ? '' : ' · ' }}
                                @endforeach
                            @else
                                De {{ $escala['minimo'] }} a {{ $escala['maximo'] }}
                            @endif
                        </p>
                    @endif
                    @include('school.exportar-calificaciones', [
                        'ruta' => 'docente.calificaciones.exportar',
                        'parametros' => ['materia_ciclo' => $contexto->materia_ciclo, 'periodo' => $contexto->periodo_id],
                        'plantilla' => $estado->editable && count($evaluaciones)
                    ])
                    @if($estado->editable && count($evaluaciones))
                        @include('docente.importar-calificaciones')
                    @endif
                    @include('school.mensajes-cierres')
                    <div class="d-inline-block small text-muted mb-2 mr-2">
                        <span class="badge badge-light border mr-1">{{ $estado->nombre }}</span> · Carga desde {{ $contexto->inicio_carga ?? 'el inicio' }} hasta {{ $estado->limite ?? 'el cierre manual' }}
                        @if($estado->solicitud) · Prórroga solicitada @endif
                    </div>
                    @if($estado->puedeSolicitar)
                        <form class="form-row mb-3" method="post" action="{{ route('docente.calificaciones.solicitud') }}">
                            @csrf
                            <input type="hidden" name="periodo" value="{{ $contexto->periodo_id }}">
                            <input type="hidden" name="materia_ciclo" value="{{ $contexto->materia_ciclo }}">
                            <div class="col-sm"><input class="form-control" name="motivo" placeholder="Motivo de la prórroga" aria-label="Motivo de la prórroga" maxlength="500" required></div>
                            <div class="col-sm-auto"><button class="btn btn-primary">Solicitar prórroga</button></div>
                        </form>
                    @endif
                    @if(!$estado->cerrado && ($estado->editable || $estado->vencido))
                        <button class="btn btn-outline-primary btn-sm mb-2" data-toggle="modal" data-target="#cierre">Revisar cierre</button>
                        <div class="modal fade" id="cierre" tabindex="-1">
                            <div class="modal-dialog modal-lg">
                                <form class="modal-content bg-white" method="post" action="{{ route('docente.calificaciones.cierre') }}">
                                    @csrf
                                    <input type="hidden" name="periodo" value="{{ $contexto->periodo_id }}">
                                    <input type="hidden" name="materia_ciclo" value="{{ $contexto->materia_ciclo }}">
                                    <input type="hidden" name="huella" value="{{ $resumen['huella'] }}">
                                    <div class="modal-header"><h5>{{ $contexto->materia }} · {{ $contexto->curso }} · {{ $contexto->periodo }}</h5></div>
                                    <div class="modal-body">
                                        @include('school.resumen-calificaciones')
                                        <p>Al confirmar se bloquea la edición de estas calificaciones.</p>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                                        <button class="btn btn-primary" {{ $resumen['permitido'] ? '' : 'disabled' }}>Confirmar cierre</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endif
                    @if($estado->editable)
                    <div class="mb-2">
                        @if($escala || $esquemas->isNotEmpty())
                            <button class="btn btn-outline-primary mb-1" data-toggle="modal" data-target="#evaluacion">Nueva evaluación</button>
                        @else
                            <p>La institución debe configurar un esquema activo.</p>
                        @endif
                        @if($escala && $alumnos->isNotEmpty())
                            <button class="btn btn-outline-primary mb-1" data-toggle="modal" data-target="#individual">Carga individual</button>
                            <button class="btn btn-primary mb-1" id="guardar" disabled>Guardar planilla</button>
                        @endif
                    </div>
                    <div id="mensaje" role="status"></div>
                    @if($alumnos->isEmpty())
                        <p>No hay alumnos matriculados en este curso.</p>
                    @elseif(!$escala)
                        <p>Creá la primera evaluación para definir el esquema del período.</p>
                    @else
                        @php($situaciones = ['aprobado' => 'Aprobado', 'no_aprobado' => 'No aprobado', 'pendiente' => 'Pendiente de calificación', 'ausente' => 'Ausente', 'no_evaluable' => 'No evaluable'])
                        <details class="small text-muted mb-2">
                            <summary class="text-primary" style="cursor:pointer">Ayuda de teclado</summary>
                            Flechas, Tab o Enter para moverte. Mayús + flechas para seleccionar. Pegá desde Excel en la primera celda. F2 para cambiar el estado.
                        </details>
                        <div class="d-flex flex-wrap align-items-center mb-2">
                            <div id="resumen" class="mr-auto" aria-live="polite"></div>
                            <label class="mb-0">Situación
                                <select id="filtro-situacion" class="form-control">
                                    <option value="">Todas</option>
                                    @foreach($situaciones as $clave => $nombre)
                                        <option value="{{ $clave }}">{{ $nombre }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <div id="planilla">
                            <table class="table table-bordered">
                                <thead><tr><th>Alumno</th>
                                    @foreach($evaluaciones as $evaluacion)
                                        <th>{{ $evaluacion->nombre }} <small class="d-block">{{ $evaluacion->criterio }}</small></th>
                                    @endforeach
                                    <th>{{ $escala['conceptos'] ? 'Concepto resultante' : 'Promedio' }}</th>
                                    <th>Situación</th>
                                </tr></thead>
                                <tbody>
                                    @foreach($alumnos as $alumno)
                                        <tr data-alumno="{{ $alumno->id }}"><th scope="row">{{ $alumno->nombre }}</th>
                                            @foreach($evaluaciones as $evaluacion)
                                                @php($nota = $notas->get($alumno->id.'-'.$evaluacion->id))
                                                <td>
                                                    <div class="d-flex">
                                                        <select class="estado form-control mr-1" aria-label="Estado · {{ $alumno->nombre }} · {{ $evaluacion->nombre }}">
                                                            <option value="">Calificada</option>
                                                            <option value="pendiente">Pendiente</option>
                                                            <option value="ausente">Ausente</option>
                                                            <option value="no_evaluable">No evaluable</option>
                                                        </select>
                                                        @php($atributo = $alumno->nombre.' · '.$evaluacion->nombre)
                                                        @if($escala['conceptos'])
                                                            <select
                                                        @else
                                                            <input inputmode="decimal" autocomplete="off"
                                                        @endif
                                                            class="valor form-control" aria-label="{{ $atributo }}"
                                                            data-alumno="{{ $alumno->id }}" data-evaluacion="{{ $evaluacion->id }}"
                                                            data-version="{{ $nota->version ?? 0 }}" data-observaciones="{{ $nota->observations ?? '' }}"
                                                            data-estado="{{ $nota->estado ?? (isset($nota->concepto) || isset($nota->grade_value) ? '' : 'pendiente') }}"
                                                            data-valor="{{ $nota->concepto ?? $nota->grade_value ?? '' }}"
                                                        @if($escala['conceptos'])
                                                            >
                                                                <option value="">Elegí</option>
                                                                @foreach($escala['conceptos'] as $concepto)
                                                                    <option value="{{ $concepto['valor'] }}">{{ $concepto['valor'] }} · {{ $concepto['label'] }}</option>
                                                                @endforeach
                                                            </select>
                                                        @else
                                                            >
                                                        @endif
                                                    </div>
                                                    <input class="justificacion form-control" maxlength="255" placeholder="Justificación obligatoria" aria-label="Justificación · {{ $atributo }}" hidden>
                                                </td>
                                            @endforeach
                                            <td class="promedio"></td>
                                            <td><span class="badge"></span>
                                                <button type="button" class="btn btn-sm btn-outline-primary ml-1" data-detalle>Detalle</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="modal fade" id="detalle" tabindex="-1" aria-labelledby="titulo-detalle">
                            <div class="modal-dialog modal-lg">
                                <form class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="titulo-detalle"></h5>
                                        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">×</button>
                                    </div>
                                    <div class="modal-body">
                                        <div role="alert"></div>
                                        <div id="desglose"></div>
                                        @if($escala['conceptos'])
                                            <div id="determinacion">
                                                <label for="concepto-resultante">Concepto resultante</label>
                                                <select class="form-control mb-3" id="concepto-resultante" required>
                                                    <option value="">Seleccioná un concepto</option>
                                                    @foreach($escala['conceptos'] as $concepto)
                                                        <option value="{{ $concepto['valor'] }}">{{ $concepto['label'] }}</option>
                                                    @endforeach
                                                </select>
                                                <button class="btn btn-primary">Guardar concepto</button>
                                            </div>
                                        @endif
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
            @foreach(['evaluacion' => 'Nueva evaluación', 'individual' => 'Carga individual'] as $modal => $titulo)
                @if($modal === 'individual' && (!$escala || $alumnos->isEmpty())) @continue @endif
                <div class="modal fade" id="{{ $modal }}" tabindex="-1" aria-label="{{ $titulo }}">
                    <div class="modal-dialog">
                        <form class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">{{ $titulo }}</h5>
                                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">×</button>
                            </div>
                            <div class="modal-body">
                                <div role="alert"></div>
                                @if($modal === 'evaluacion')
                                    <label for="esquema">Esquema</label>
                                    <select id="esquema" class="form-control mb-3">
                                        @if($escala)
                                            <option value="{{ $evaluaciones->first()->grading_scheme_id }}">{{ $escala['nombre'] }}</option>
                                        @else
                                            @foreach($esquemas as $id => $opcion)
                                                <option value="{{ $id }}">{{ $opcion['nombre'] }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                    <label for="nombre">Nombre</label>
                                    <input id="nombre" class="form-control mb-3" maxlength="120" required>
                                    <div id="criterios">
                                        <label for="criterio">Criterio</label>
                                        <select id="criterio" class="form-control"></select>
                                    </div>
                                @else
                                    <label for="alumno">Alumno</label>
                                    <select id="alumno" class="form-control mb-3">
                                        @foreach($alumnos as $alumno)<option value="{{ $alumno->id }}">{{ $alumno->nombre }}</option>@endforeach
                                    </select>
                                    <label for="actividad">Evaluación</label>
                                    <select id="actividad" class="form-control mb-3">
                                        @foreach($evaluaciones as $evaluacion)<option value="{{ $evaluacion->id }}">{{ $evaluacion->nombre }}</option>@endforeach
                                    </select>
                                    <label for="estado">Estado</label>
                                    <select id="estado" class="form-control mb-3">
                                        <option value="">Calificada</option>
                                        <option value="pendiente">Pendiente de calificación</option>
                                        <option value="ausente">Ausente</option>
                                        <option value="no_evaluable">No evaluable</option>
                                    </select>
                                    <label for="valor">Calificación</label>
                                    @if($escala['conceptos'])
                                        <select id="valor" class="form-control mb-3" required>
                                            <option value="">Seleccioná un concepto</option>
                                            @foreach($escala['conceptos'] as $concepto)
                                                <option value="{{ $concepto['valor'] }}">{{ $concepto['label'] }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input id="valor" class="form-control mb-3" inputmode="decimal" required>
                                    @endif
                                    <label for="observaciones">Observaciones o justificación para no evaluable</label>
                                    <textarea id="observaciones" class="form-control" maxlength="255"></textarea>
                                @endif
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                                <button class="btn btn-primary">Guardar</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endforeach
            @else
                <div class="card"><div class="card-body">@include('school.resumen-calificaciones')</div></div>
            @endif
        @endif
    </div>
</div>
@endsection

@push('scripts')
@if($contexto)
<script src="{{ asset('js/listados-calificaciones.js') }}?v={{ filemtime(public_path('js/listados-calificaciones.js')) }}"></script>
@endif
<script src="{{ asset('js/calificaciones.js') }}?v={{ filemtime(public_path('js/calificaciones.js')) }}"></script>
<script>
    iniciarCalificaciones(@json($contextos), @json($contexto), @json($escala), @json($esquemas), @json($resultados), @json($situaciones ?? []), {
        guardar: @json(route('docente.calificaciones.guardar')),
        previsualizar: @json(route('docente.calificaciones.previsualizar')),
        evaluacion: @json(route('docente.calificaciones.evaluaciones')),
        token: @json(csrf_token())
    });
</script>
@endpush

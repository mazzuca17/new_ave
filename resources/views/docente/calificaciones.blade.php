@extends('layouts.app_system')

@push('styles')
<style>
    #planilla { overflow: auto; max-height: 65vh; }
    #planilla th { background: #f5f7fd; position: sticky; left: 0; z-index: 1; }
    #planilla thead th { top: 0; left: auto; z-index: 2; }
    #planilla thead th:first-child { left: 0; z-index: 3; }
    #planilla th, #planilla td { min-width: 145px; padding: .5rem !important; }
    #planilla input.modificada { background: #fff3cd; }
    #planilla input.is-invalid { background-color: #f8d7da; }
    #planilla input.seleccionada { outline: 2px solid #1572e8; }
    @media (max-width: 576px) {
        #planilla th:first-child { min-width: 112px; max-width: 112px; overflow-wrap: anywhere; }
    }
</style>
@endpush

@section('content')
<div class="content">
    <div class="page-inner">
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
                    <div class="mb-3">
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
                        <p class="text-muted">Usá las flechas, Tab o Enter para moverte. Seleccioná un rango con Mayús y las flechas para copiarlo. Pegá desde Excel en la primera celda. Amarillo indica cambios y rojo indica errores.</p>
                        <div id="planilla">
                            <table class="table table-bordered">
                                <thead><tr><th>Alumno</th>
                                    @foreach($evaluaciones as $evaluacion)
                                        <th>{{ $evaluacion->nombre }} <small class="d-block">{{ $evaluacion->criterio }}</small></th>
                                    @endforeach
                                </tr></thead>
                                <tbody>
                                    @foreach($alumnos as $alumno)
                                        <tr><th scope="row">{{ $alumno->nombre }}</th>
                                            @foreach($evaluaciones as $evaluacion)
                                                @php($nota = $notas->get($alumno->id.'-'.$evaluacion->id))
                                                <td><input class="form-control" aria-label="{{ $alumno->nombre }} · {{ $evaluacion->nombre }}"
                                                    data-alumno="{{ $alumno->id }}" data-evaluacion="{{ $evaluacion->id }}"
                                                    data-version="{{ $nota->version ?? 0 }}" data-observaciones="{{ $nota->observations ?? '' }}"
                                                    value="{{ $nota->concepto ?? $nota->grade_value ?? '' }}" autocomplete="off"
                                                    inputmode="{{ $escala['conceptos'] ? 'text' : 'decimal' }}"></td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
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
                                    <label for="observaciones">Observaciones</label>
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
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/calificaciones.js') }}"></script>
<script>
    iniciarCalificaciones(@json($contextos), @json($contexto), @json($escala), @json($esquemas), {
        guardar: @json(route('docente.calificaciones.guardar')),
        evaluacion: @json(route('docente.calificaciones.evaluaciones')),
        token: @json(csrf_token())
    });
</script>
@endpush

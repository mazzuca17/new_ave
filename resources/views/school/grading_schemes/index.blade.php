@extends('layouts.app_system')

@section('content')
<div class="content">
    <div class="page-inner">
        <h4 class="page-title mb-4">Esquemas de calificación</h4>
        @include('partials.mensajes')
        <div class="card">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
                    <a class="btn btn-primary mb-2" data-esquema="Nuevo esquema" href="{{ route('school.grading_schemes.create') }}">Nuevo esquema</a>
                    <label class="d-flex align-items-center mb-2">
                        Estado
                        <select class="form-control ml-2" id="estado">
                            <option value="">Todos</option>
                            <option>Activo</option>
                            <option>Inactivo</option>
                        </select>
                    </label>
                </div>
                <table id="esquemas" class="table table-striped table-hover w-100">
                    <thead>
                        <tr>
                            <th>Nombre</th><th>Tipo de escala</th><th>Escala</th>
                            <th>Tipo de promedio</th><th>Estado</th><th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('school.grading_schemes.registros')
                    </tbody>
                </table>
            </div>
        </div>
        @foreach($historicas as $fila)
            @php($escala = $fila->escala)
            <form class="card p-3" method="post" action="{{ route('school.grading_schemes.regularizar', $fila->id) }}">
                @csrf
                @include('invitaciones.contexto')
                <h4>Reglas históricas pendientes - {{ $escala['nombre'] }}</h4>
                <p>{{ $fila->materia }} · {{ $fila->curso }} · {{ $fila->ciclo }} · {{ $fila->periodo }}</p>
                @foreach($fila->faltantes['conceptos'] as $indice => $concepto)
                    <label>{{ $concepto['valor'] }} · {{ $concepto['label'] }}
                        <select class="form-control" name="conceptos[{{ $indice }}]" required>
                            <option value="">Seleccioná una situación</option>
                            <option value="1">Aprobado</option>
                            <option value="0">No aprobado</option>
                        </select>
                    </label>
                @endforeach
                @if($fila->faltantes['aprobacion'])
                    <label>Nota de aprobación
                        <input class="form-control" name="aprobacion" type="number" step="0.01" min="{{ $escala['minimo'] }}" max="{{ $escala['maximo'] }}" required>
                    </label>
                @endif
                @if($fila->faltantes['decimales'])
                    <label>Decimales del promedio
                        <input class="form-control" name="decimales" type="number" min="0" max="2" required>
                    </label>
                @endif
                @if($fila->faltantes['redondeo'])
                    <label>Redondeo
                        <select class="form-control" name="redondeo" required>
                            <option value="">Seleccioná un método</option>
                            @foreach(['convencional' => 'Convencional', 'truncar' => 'Truncar', 'arriba' => 'Hacia arriba', 'abajo' => 'Hacia abajo'] as $metodo => $nombre)
                                <option value="{{ $metodo }}">{{ $nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if($fila->faltantes['pesos'])
                    @foreach($escala['criterios'] as $indice => $criterio)
                        <label>{{ $criterio }} (%)
                            <input type="hidden" name="ponderaciones[{{ $indice }}][nombre]" value="{{ $criterio }}">
                            <input class="form-control" name="ponderaciones[{{ $indice }}][porcentaje]" type="number" step="0.01" min="0.01" max="100" required>
                        </label>
                    @endforeach
                @endif
                <label>Motivo y fuente de las reglas históricas
                    <textarea class="form-control" name="motivo" maxlength="500" required></textarea>
                </label>
                <button class="btn btn-primary" type="submit">Registrar reglas históricas</button>
            </form>
        @endforeach
    </div>
</div>
<div class="modal fade" id="modalEsquema" tabindex="-1" role="dialog" aria-labelledby="tituloEsquema" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="tituloEsquema"></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body"></div>
        </div>
    </div>
</div>
<style>
    @media (min-width: 1200px) {
        #modalEsquema .modal-xl { max-width: 1140px; }
    }
</style>
@endsection

@push('scripts')
<script src="{{ asset('js/listados-calificaciones.js') }}"></script>
<script src="{{ asset('js/configuracion-calificaciones.js') }}"></script>
@endpush

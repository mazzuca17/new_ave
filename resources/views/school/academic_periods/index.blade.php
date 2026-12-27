@extends('layouts.app_system')

@section('content')
<div class="content">
    <div class="page-inner">
        <h4 class="page-title mb-4">Períodos académicos</h4>
        @if($ciclo)
            @php
                $recuperar = $errors->any() && !$errors->has('periodo') && old('academic_years_id') == $ciclo->id
                    && (!old('periodo_id') || $periodos->where('calificaciones_count', 0)->contains('id', old('periodo_id')));
            @endphp
            <div class="card">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
                        <form method="GET" action="{{ route('school.academic_periods.index') }}" class="mb-2">
                            <label for="ciclo">Ciclo lectivo</label>
                            <select class="form-control" name="ciclo" id="ciclo" onchange="this.form.submit()">
                                @foreach($ciclos as $opcion)
                                    <option value="{{ $opcion->id }}" {{ $opcion->id === $ciclo->id ? 'selected' : '' }}>{{ $opcion->name }}</option>
                                @endforeach
                            </select>
                            <small>{{ date('d/m/Y', strtotime($ciclo->start_date)) }} al {{ date('d/m/Y', strtotime($ciclo->end_date)) }}</small>
                        </form>
                        <button class="btn btn-primary mb-2" data-toggle="modal" data-target="#periodo">Nuevo período</button>
                    </div>
                    @if(!$recuperar)
                        @include('partials.mensajes')
                    @endif
                    <table id="periodos" class="table table-striped table-hover w-100">
                        <thead>
                            <tr><th>Orden</th><th>Nombre</th><th>Fecha de inicio</th><th>Fecha de finalización</th><th>Acciones</th></tr>
                        </thead>
                        <tbody>
                            @foreach($periodos as $periodo)
                                <tr>
                                    <td>{{ $periodo->orden }}</td>
                                    <td class="text-break">{{ $periodo->name }}</td>
                                    @foreach([$periodo->start_date, $periodo->end_date] as $fecha)
                                        <td data-order="{{ $fecha }}">{{ date('d/m/Y', strtotime($fecha)) }}</td>
                                    @endforeach
                                    <td>
                                        @if($periodo->calificaciones_count)
                                            <span class="badge badge-secondary">Con calificaciones · Edición bloqueada</span>
                                        @else
                                            <button class="btn btn-sm btn-primary" data-toggle="modal" data-target="#periodo"
                                                    data-id="{{ $periodo->id }}" data-url="{{ route('school.academic_periods.update', $periodo) }}"
                                                    data-nombre="{{ $periodo->name }}" data-orden="{{ $periodo->orden }}"
                                                    data-inicio="{{ $periodo->start_date }}" data-fin="{{ $periodo->end_date }}">Editar</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @include('school.academic_periods.formulario')
        @else
            <p>Para configurar períodos, primero creá un ciclo lectivo.</p>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/listados-calificaciones.js') }}"></script>
@endpush

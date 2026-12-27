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

@extends('layouts.app_system')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')
    <div class="content ave-presentacion">
        <div class="page-inner mt--20">
            <div class="container">
                <div class="row">
                    <div class="col-md-12">
                        @if (Session::has('success'))
                            <div class="alert alert-success">
                                {{ Session::get('success') }}
                            </div>
                        @endif

                        @if (Session::has('danger'))
                            <div class="alert alert-danger">
                                {{ Session::get('danger') }}
                            </div>
                        @endif

                        <div class="card">
                            <div class='card-header d-flex flex-column flex-md-row justify-content-between align-items-md-center'>
                                <div class='card-title'>Profesores</div>
                                <div>
                                    <button id="reloadTable" class="btn btn-secondary mr-2 mb-2 mb-md-0">Actualizar</button>
                                    <a href="{{ route('school.docentes.new') }}" class="btn btn-primary">Nuevo profesor</a>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table id="docentesTable" class="table table-striped table-hover" style="width:100%">
                                        <thead>
                                            <tr>
                                                <th>Apellido</th>
                                                <th>Nombre</th>
                                                <th>Email</th>
                                                <th>Cantidad de materias</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/core/jquery.3.2.1.min.js') }}"></script>
    <script src="{{ asset('js/plugin/datatables/datatables.min.js') }}"></script>

    <script>
        $(document).ready(function() {
            let table = $('#docentesTable').DataTable({
                processing: true,
                serverSide: true,
                ajax: "{{ route('school.docentes.data') }}",
                columns: [{
                        data: 'last_name',
                        name: 'last_name'
                    }, {
                        data: 'name',
                        name: 'name'
                    },
                    {
                        data: 'email',
                        name: 'email'
                    },
                    {
                        data: 'count_materias',
                        name: 'count_materias'
                    },

                    {
                        data: 'actions',
                        name: 'actions',
                        orderable: false,
                        searchable: false
                    }
                ],
                language: {
                    search: "Buscar:",
                    emptyTable: "No hay registros disponibles.",
                    zeroRecords: "No se encontraron resultados.",
                    infoEmpty: "Sin registros para mostrar",
                    lengthMenu: "Mostrar _MENU_ registros",
                    info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
                    paginate: {
                        first: "Primero",
                        last: "Último",
                        next: "Siguiente",
                        previous: "Anterior"
                    }
                }
            });

            $('#reloadTable').on('click', function() {
                table.ajax.reload();
            });
        });
    </script>
@endsection

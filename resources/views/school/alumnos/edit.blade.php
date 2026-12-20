@extends('layouts.app_system')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')
    <div class="content ave-presentacion">
        <div class="page-inner">
            <div class="page-header"><h4 class="page-title">Editar Alumno</h4></div>
            <div class="row justify-content-center">
                <div class="col-md-10">
                    <div class="card">
                        <div class="card-header"><h5 class="card-title">Datos del Alumno</h5></div>
                        <form action="{{ route('school.alumnos.save_edit') }}" method="POST">
                            @csrf
                            <input type="hidden" name="student_id" value="{{ $alumno->id }}">
                            <div class="card-body">
                                @include('school.partials.datos_personales', ['usuario' => $alumno->user])
                                @include('school.alumnos.inscripciones')
                                <div class="row">
                                    @foreach (['anio_ingreso' => 'Año de ingreso', 'nombre_tutor' => 'Nombre del tutor', 'telefono_tutor' => 'Teléfono del tutor', 'seguro_medico' => 'Seguro médico', 'contacto_emergencia' => 'Contacto de emergencia'] as $campo => $etiqueta)
                                        <div class="col-md-6">
                                            <div class="form-group form-group-default">
                                                <label>{{ $etiqueta }}</label>
                                                <input type="text" class="form-control" name="{{ $campo }}" value="{{ old($campo, $alumno->$campo) }}">
                                                @error($campo)
                                                    <span class="invalid-feedback d-block">{{ $message }}</span>
                                                @enderror
                                            </div>
                                        </div>
                                    @endforeach
                                    <div class="col-md-6">
                                        <div class="form-group form-group-default">
                                            <label>Alergias</label>
                                            <textarea class="form-control" name="alergias">{{ old('alergias', $alumno->alergias) }}</textarea>
                                            @error('alergias')
                                                <span class="invalid-feedback d-block">{{ $message }}</span>
                                            @enderror
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer d-flex flex-wrap justify-content-end">
                                <button class="btn btn-success mr-2 mb-2">Actualizar Alumno</button>
                                <a href="{{ route('school.alumnos.index') }}" class="btn btn-secondary mb-2">Cancelar</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

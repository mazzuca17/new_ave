@extends('layouts.app_system')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')
    <div class="content ave-presentacion">
        <div class="page-inner">
            <div class="row justify-content-center">
                <div class="col-12">
                    <div class="page-header mb-4">
                        <h4 class="page-title">Crear institución</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            <p>La institución se crea suspendida, sin cuentas personales ni contraseñas automáticas. Requiere configuración y un administrador operativo para activarse.</p>
                            <form method="POST" action="{{ route('admin.schools.store') }}" class="mb-3">
                                @csrf
                                @include('invitaciones.contexto')
                                <div class="form-group">
                                    <label for="name_school">Nombre institucional</label>
                                    <input id="name_school" name="name_school" required maxlength="255" class="form-control">
                                </div>
                                <div class="form-group">
                                    <label for="description">Descripción</label>
                                    <textarea id="description" name="description" required maxlength="10000" class="form-control">
                                    </textarea>
                                </div>
                                <button class="btn btn-primary mt-3">Crear institución suspendida</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

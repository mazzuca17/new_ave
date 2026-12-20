@extends('layouts.app_system')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/presentacion-ave01307.css') }}">
@endpush

@section('content')

    <div class="content ave-presentacion">
        <div class="page-inner">
            <div class="page-header">
                <h4 class="page-title">Perfil del Docente</h4>
            </div>

            <div class="row">
                <!-- Columna de perfil -->
                <div class="col-md-3">
                    <div class="card shadow-sm">
                        <div class="card-body text-center">
                            <!-- Imagen de perfil -->
                            @if ($prof->user->image_profile)
                                <img src="{{ asset('storage/' . $prof->user->image_profile) }}" alt="Foto de Perfil"
                                    class="rounded-circle mb-3" width="150">
                            @else
                                <div class="avatar avatar-xxl">
                                    <span class="avatar-title rounded-circle border border-white" width="150">
                                        {{ strtoupper(substr($prof->user->name, 0, 1)) . strtoupper(substr($prof->user->last_name, 0, 1)) }}

                                    </span>

                                </div>
                            @endif


                            <h5 class="card-title">{{ $prof->user->name }} </h5>
                            <h5 class="card-title">{{ $prof->user->last_name }}</h5>
                        </div>
                        <div class="card-footer text-center">
                            <a href="{{ route('school.docentes.index') }}" class="btn btn-primary">Volver a la lista</a>
                        </div>
                    </div>
                </div>

                <div class="col-md-9">
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <!-- Pestañas -->
                            <ul class="nav nav-tabs" id="myTab" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <a class="nav-link active" id="datos-tab" data-toggle="tab" href="#datos"
                                        role="tab" aria-controls="datos" aria-selected="true">Datos personales</a>
                                </li>
                            </ul>
                            @include('school.profesors.profile.personal_data')
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

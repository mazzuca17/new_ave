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
                        <h4 class="page-title">Responsabilidades de alumnos</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('responsabilidades.mensajes')
                            <p>El parentesco declarado no acredita representación ni concede acceso. La verificación institucional es manual.</p>
                            <form method="POST" action="{{ route('school.responsabilidades.solicitar') }}" class="mb-3">
                                @csrf
                                @include('invitaciones.contexto')
                                <div class="form-group">
                                    <label for="student_id">Alumno de esta institución</label>
                                    <select id="student_id" name="student_id" required class="form-control">
                                        @foreach($alumnos as $alumno)
                                            <option value="{{ $alumno->id }}">{{ $alumno->user->name }} {{ $alumno->user->last_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="email">Correo de la cuenta del responsable</label>
                                    <input id="email" type="email" name="email" required maxlength="255" class="form-control">
                                </div>
                                <div class="form-group">
                                    <label for="parentesco_declarado">Parentesco declarado</label>
                                    <select id="parentesco_declarado" name="parentesco_declarado" class="form-control">
                                        @foreach(\App\Services\ResponsabilidadAlumnoService::PARENTESCOS as $parentesco)
                                            <option value="{{ $parentesco }}">{{ ucfirst(str_replace('_', ' ', $parentesco)) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button class="btn btn-primary mt-3">Registrar solicitud</button>
                            </form>
                            <p class="mt-3">Si no existe una cuenta, el titular deberá completar el registro existente y la institución emitir una solicitud nueva después del vencimiento. No se crean cuentas por coincidencia de datos.</p>
                            <ul class="list-group list-group-flush mb-3">
                                @forelse($responsabilidades as $r)
                                    <li class="list-group-item px-0">
                                        <a href="{{ route('school.responsabilidades.show', $r->id) }}" class="btn btn-link px-0 mr-3 mb-2">{{ $r->id }} — @include('partials.estado', ['estado' => $r->estado])</a>
                                    </li>
                                @empty
                                    <li class="list-group-item text-center text-muted py-4">Sin responsabilidades registradas.</li>
                                @endforelse
                            </ul>
                            {{ $responsabilidades->links() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

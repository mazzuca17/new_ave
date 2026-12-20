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
                        <h4 class="page-title">Gestión de responsabilidad</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('responsabilidades.mensajes')
                            <p>Alumno: {{ $r->alumno->user->name }} {{ $r->alumno->user->last_name }}</p>
                            <p>Estado del trámite: @include('partials.estado', ['estado' => $r->estado]). Parentesco declarado: {{ str_replace('_', ' ', $r->parentesco_declarado) }}.</p>
                            <p>Aprobación: {{ $r->aprobada_at ?? 'Pendiente' }}. Aceptación: {{ $r->aceptada_at ?? 'Pendiente' }}.</p>
                            @include('responsabilidades.estado_acceso')
                            <p>Verificación: {{ $r->tipo_verificacion }}. Referencia interna: {{ $r->referencia_interna }}.</p>
                            <form method="POST" action="{{ route('school.responsabilidades.operar', $r->id) }}" class="mb-3">
                                @csrf
                                @include('invitaciones.contexto')
                                <input type="hidden" name="operacion_id" value="{{ (string) Illuminate\Support\Str::uuid() }}">
                                <input type="hidden" name="version" value="{{ app(\App\Services\ResponsabilidadAlumnoService::class)->version($r) }}">
                                <div class="form-group">
                                    <label for="operacion">Operación</label>
                                    <select id="operacion" name="operacion" class="form-control">
                                        <option value="aprobar">Verificar y aprobar</option>
                                        <option value="suspender">Suspender</option>
                                        <option value="revocar">Revocar</option>
                                        <option value="revision">Dejar en revisión por controversia</option>
                                        <option value="renovar">Iniciar nueva verificación y aceptación</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="motivo">Motivo</label>
                                    <input id="motivo" name="motivo" required maxlength="255" class="form-control">
                                </div>
                                <div class="form-group">
                                    <label for="tipo_verificacion">Tipo de verificación manual (obligatorio al aprobar)</label>
                                    <input id="tipo_verificacion" name="tipo_verificacion" maxlength="255" class="form-control">
                                </div>
                                <div class="form-group">
                                    <label for="referencia_interna">Referencia interna (sin documentos ni datos sensibles)</label>
                                    <input id="referencia_interna" name="referencia_interna" maxlength="255" class="form-control">
                                </div>
                                <div class="form-group">
                                    <label for="nuevo_parentesco">Cambiar parentesco declarado (sólo al iniciar una nueva verificación)</label>
                                    <select id="nuevo_parentesco" name="nuevo_parentesco" class="form-control">
                                        <option value="">Conservar declaración actual</option>
                                        @foreach(\App\Services\ResponsabilidadAlumnoService::PARENTESCOS as $parentesco)
                                            <option value="{{ $parentesco }}">{{ ucfirst(str_replace('_', ' ', $parentesco)) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button class="btn btn-primary mt-3">Registrar operación</button>
                            </form>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Historial de operaciones</h5>
                        </div>
                        <div class="card-body">
                            <ul class="list-group list-group-flush mb-3">
                                @forelse($operaciones as $operacion)
                                    <li class="list-group-item px-0">{{ $operacion->fecha }} — {{ $operacion->operacion }} — {{ $operacion->motivo }} — Responsable: {{ $operacion->responsable_id }}</li>
                                @empty
                                    <li class="list-group-item text-center text-muted py-4">Sin operaciones registradas.</li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

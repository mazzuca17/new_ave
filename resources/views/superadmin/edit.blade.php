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
                        <h4 class="page-title">{{ $school->name }} — Institución {{ $school->id }}</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            <p>Estado: @include('partials.estado', ['estado' => $school->estado]). Versión: {{ $school->version_institucional }}. Administradores operativos: {{ $administradores->count() }}.</p>
                            @if($administradores->isEmpty()) <p>Se requiere una designación administrativa válida. El Superadmin conserva la recuperación; no se habilita acceso a legajos.</p> @endif
                            <form method="POST" action="{{ route('admin.schools.update') }}" class="mb-3">
                                @csrf @include('invitaciones.contexto')
                                <input type="hidden" name="school_id" value="{{ $school->id }}">
                                <div class="form-group">
                                    <label>Nombre institucional</label>
                                    <input name="name_school" value="{{ $school->name }}" required maxlength="255" class="form-control">
                                </div>
                                <div class="form-group">
                                    <label>Descripción</label>
                                    <textarea name="description" required maxlength="10000" class="form-control">{{ $school->description }}</textarea>
                                </div>
                                <button class="btn btn-primary my-2">Guardar datos institucionales</button>
                            </form>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Ciclo de vida institucional</h5>
                        </div>
                        <div class="card-body">
                            <p>Suspender o cerrar impide la operación sin finalizar vínculos individuales. Reactivar exige un administrador operativo y no restaura registros revocados o finalizados.</p>
                            <form method="POST" action="{{ route('admin.schools.destroy') }}" class="mb-3">
                                @csrf @include('invitaciones.contexto')
                                <input type="hidden" name="school_id" value="{{ $school->id }}">
                                <input type="hidden" name="version" value="{{ $school->version_institucional }}">
                                <input type="hidden" name="operacion_id" value="{{ (string) Illuminate\Support\Str::uuid() }}">
                                <div class="form-group">
                                    <label for="operacion-institucional">Operación</label>
                                    <select id="operacion-institucional" name="operacion" class="form-control">
                                        @if($school->estado === 'cerrada')
                                            <option value="reabrir">Reabrir explícitamente la institución cerrada</option>
                                        @else
                                            @if($school->estado !== 'activa') <option value="activar">Activar institución configurada</option> @endif
                                            @if($school->estado !== 'suspendida') <option value="suspender">Suspender temporalmente</option> @endif
                                            <option value="cerrar">Cerrar institución</option>
                                        @endif
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Motivo obligatorio</label>
                                    <input name="motivo" required maxlength="255" class="form-control">
                                </div>
                                <label class="d-block my-3">
                                <input type="checkbox" name="confirmar" value="1" required> Confirmo expresamente la transición seleccionada.</label>
                                <button class="btn btn-warning my-2">Registrar transición</button>
                            </form>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Designación administrativa</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('admin.schools.designar', $school->id) }}" class="mb-3">
                                @csrf @include('invitaciones.contexto')
                                <div class="form-group">
                                    <label>Correo de una cuenta personal existente y verificada</label>
                                    <input type="email" name="email" required class="form-control">
                                </div>
                                <div class="form-group">
                                    <label>Motivo</label>
                                    <input name="motivo" required maxlength="255" class="form-control">
                                </div>
                                <button class="btn btn-primary my-2">Solicitar aceptación del administrador</button>
                            </form>
                            <p>Las designaciones pueden completarse en instituciones inactivas sin habilitar su operación. Una cuenta con otra pertenencia legacy no cuenta como administrador operativo aquí.</p>
                            @forelse($designaciones as $d)
                                <p>{{ $d->id }} — Usuario {{ $d->destinatario_id }} — @include('partials.estado', ['estado' => $d->estado]) — Vence {{ $d->expires_at }}</p>
                                @if($d->estado === 'pendiente')
                                    <form method="POST" action="{{ route('admin.schools.revocar_designacion', $d->id) }}" class="mb-3 border-bottom pb-3">
                                        @csrf @include('invitaciones.contexto')
                                        <div class="form-group">
                                            <label for="motivo-revocacion-{{ $d->id }}">Motivo de revocación</label>
                                            <input id="motivo-revocacion-{{ $d->id }}" name="motivo" required maxlength="255" placeholder="Motivo de revocación" class="form-control">
                                        </div>
                                        <button class="btn btn-outline-danger">Revocar solicitud pendiente</button>
                                    </form>
                                @endif
                            @empty
                                <p class="text-center text-muted py-4">Sin designaciones registradas.</p>
                            @endforelse
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Administradores operativos</h5>
                        </div>
                        <div class="card-body">
                            <p>Si se revocó el permiso base, su recuperación afecta al rol Colegio de esta institución. No reabre membresías ni períodos de rol finalizados.</p>
                            <form method="POST" action="{{ route('admin.schools.recuperar_permiso', $school->id) }}" class="mb-3">
                                @csrf @include('invitaciones.contexto')
                                <div class="form-group">
                                    <label for="motivo-recuperacion">Motivo de recuperación del permiso</label>
                                    <input id="motivo-recuperacion" name="motivo" required maxlength="255" placeholder="Motivo de recuperación del permiso" class="form-control">
                                </div>
                                <label class="d-block my-3">
                                <input type="checkbox" name="confirmar" value="1" required> Confirmo recuperar el permiso administrar institución para el rol Colegio.</label>
                                <button class="btn btn-outline-warning">Recuperar permiso base</button>
                            </form>
                            @forelse($administradores as $m)
                                <p>{{ $m->user->name }} — {{ $m->user->email }} — Membresía {{ $m->id }}</p>
                                <form method="POST" action="{{ route('admin.schools.retirar_administrador', [$school->id, $m->id]) }}" class="mb-3">
                                    @csrf @include('invitaciones.contexto')
                                    <div class="form-group">
                                        <label for="motivo-retiro-{{ $m->id }}">Motivo del retiro administrativo</label>
                                        <input id="motivo-retiro-{{ $m->id }}" name="motivo" required maxlength="255" placeholder="Motivo del retiro administrativo" class="form-control">
                                    </div>
                                    <button class="btn btn-outline-danger">Retirar únicamente el rol Colegio</button>
                                </form>
                            @empty
                                <p class="text-center text-muted py-4">Sin administradores operativos.</p>
                            @endforelse
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Historial institucional</h5>
                        </div>
                        <div class="card-body">
                            <ul class="list-group list-group-flush mb-3">
                                @forelse($historial as $operacion)
                                    <li class="list-group-item px-0">{{ $operacion->fecha }} — {{ $operacion->operacion }} — {{ $operacion->estado_anterior ?? 'Sin estado previo' }} → {{ $operacion->estado_nuevo }} — {{ $operacion->motivo }} — Responsable {{ $operacion->responsable_id ?? 'Migración' }}</li>
                                @empty
                                    <li class="text-center text-muted py-4">Sin operaciones registradas.</li>
                                @endforelse
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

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
                        <h4 class="page-title">Vigencia del perfil {{ $tipo }}</h4>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            @include('partials.mensajes')
                            <p>{{ $perfil->user->name }} {{ $perfil->user->last_name }}</p>
                            <p>La operación afecta únicamente este perfil institucional y su rol asociado. La membresía y los demás roles se conservan.</p>
                            <p>Una reincorporación conserva el perfil y abre un nuevo período. No reactiva inscripciones ni asignaciones anteriores.</p>
                            @if($tipo === 'alumno')
                                <p>El traslado retira las inscripciones en curso de esta institución. El destino debe gestionar su propia invitación y aceptación; no recibe el historial de origen.</p>
                            @endif
                            @if($periodos->isNotEmpty())
                                <form method="POST" action="{{ route('school.perfiles.vigencia.store', [$tipo, $perfil->id]) }}" class="mb-3">
                                    @csrf
                                    <input type="hidden" name="context_token" value="{{ session('institution_context.token') }}">
                                    <input type="hidden" name="periodo_id" value="{{ $periodos->first()->id }}">
                                    <input type="hidden" name="operacion_id" value="{{ (string) Illuminate\Support\Str::uuid() }}">
                                    <div class="form-group">
                                        <label for="operacion">Operación</label>
                                        <select id="operacion" name="operacion" required class="form-control">
                                            <option value="suspender">Suspender temporalmente</option>
                                            <option value="baja">Finalizar el período del perfil</option>
                                            <option value="reincorporar">Reincorporar sin reactivar registros anteriores</option>
                                            <option value="revocar_rol">Revocar únicamente el rol</option>
                                            <option value="restituir_rol">Restituir únicamente el rol de un perfil activo</option>
                                            @if($tipo === 'alumno')
                                                <option value="traslado">Finalizar por traslado (origen)</option>
                                            @endif
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="motivo">Motivo</label>
                                        <textarea id="motivo" name="motivo" maxlength="255" required class="form-control">{{ old('motivo') }}</textarea>
                                    </div>
                                    <button type="submit" class="btn btn-primary">Registrar operación</button>
                                </form>
                            @endif
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Períodos del perfil</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Estado</th>
                                            <th>Inicio</th>
                                            <th>Fin</th>
                                            <th>Motivo de apertura</th>
                                            <th>Motivo de cierre</th>
                                            <th>Responsables (apertura / cierre)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($periodos as $periodo)
                                            <tr>
                                                <td>{{ $periodo->id }}</td>
                                                <td>@include('partials.estado', ['estado' => $periodo->estado])</td>
                                                <td>{{ $periodo->inicio }}</td>
                                                <td>{{ $periodo->fin ?? 'Abierto' }}</td>
                                                <td>{{ $periodo->motivo }}</td>
                                                <td>{{ $periodo->motivo_cierre }}</td>
                                                <td>{{ $periodo->created_by }} / {{ $periodo->ended_by }}</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="7" class="text-center text-muted py-4">Sin períodos registrados.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Operaciones registradas</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>Fecha</th>
                                            <th>Operación</th>
                                            <th>Motivo</th>
                                            <th>Responsable</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($operaciones as $operacion)
                                            <tr>
                                                <td>{{ $operacion->fecha }}</td>
                                                <td>{{ $operacion->operacion }}</td>
                                                <td>{{ $operacion->motivo }}</td>
                                                <td>{{ $operacion->responsable_id }}</td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="4" class="text-center text-muted py-4">Sin operaciones registradas.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

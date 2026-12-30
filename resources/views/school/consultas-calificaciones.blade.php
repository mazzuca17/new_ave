@extends('layouts.app_system')
@include('school.estilos-detalle-cierre')

@push('styles')
<style>
    #consultas_wrapper table.dataTable thead th::before { display: none; }
    #consultas_wrapper table.dataTable thead th.sorting,
    #consultas_wrapper table.dataTable thead th.sorting_asc,
    #consultas_wrapper table.dataTable thead th.sorting_desc { background-image: none; }
    #consultas td { vertical-align: middle; padding: .55rem !important; }
    @media (max-width: 575.98px) {
        .detalle-cierre .badge { padding: .35rem .25rem; }
    }
    @media (min-width: 992px) {
        .detalle-cierre .modal-lg { max-width: 90%; }
    }
</style>
@endpush

@section('content')
<div class="content">
    <div class="page-inner">
        <h4 class="page-title">Calificaciones</h4>
        @include('school.mensajes-cierres')
        @if($colegio)
            <button class="btn btn-outline-primary mb-3" data-toggle="modal" data-target="#publicaciones">Publicaciones y boletines</button>
        @endif
        <div class="card bg-white">
            <div class="card-body">
                <form class="form-row align-items-end mb-3" method="get">
                    @foreach($opciones as $campo => $lista)
                        @php($titulos = ['ciclo'=>'Ciclo lectivo','curso'=>'Curso','periodo'=>'Período','etapa'=>'Período','alumno'=>'Alumno','materia'=>'Materia','situacion'=>'Situación'])
                        <div class="col-6 col-md-4 col-xl-{{ $personal ? 3 : 2 }} mb-2">
                            <label for="{{ $campo }}">{{ $titulos[$campo] }}</label>
                            <select class="form-control" name="{{ $campo }}" id="{{ $campo }}" {{ $personal && $campo !== 'etapa' ? 'data-actualizar' : '' }}>
                                @if(!$personal || $campo === 'etapa')
                                    <option value="">{{ $personal ? 'Ciclo completo' : 'Todos' }}</option>
                                @endif
                                @foreach($lista as $valor => $texto)
                                    <option value="{{ $valor }}" {{ (string) ($seleccion[$campo] ?? '') === (string) $valor ? 'selected' : '' }}>{{ $texto }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div class="col-12">
                        @unless($personal)
                            <label class="mr-2"><input type="checkbox" name="recuperatorios" value="1" {{ request('recuperatorios') ? 'checked' : '' }}> Con recuperatorios</label>
                        @endunless
                        <button class="btn btn-sm btn-primary">Filtrar</button>
                        <a class="btn btn-sm btn-secondary" href="{{ route('consultas.calificaciones') }}">Limpiar</a>
                        @if(!$personal && $filas->isNotEmpty())
                            @foreach(['pdf'=>'Informe PDF','xlsx'=>'Excel','csv'=>'CSV'] as $formato => $titulo)
                                <button name="formato" value="{{ $formato }}" class="btn btn-sm btn-outline-primary">{{ $titulo }}</button>
                            @endforeach
                        @endif
                    </div>
                </form>
                @if($personal && $filas->isNotEmpty())
                    <div class="mb-3">
                        <button class="btn btn-primary mr-1" data-toggle="modal" data-target="#boletin">Ver boletín</button>
                        <a class="btn btn-outline-primary" href="{{ route('consultas.calificaciones', $seleccion + ['formato'=>'consolidado']) }}">Descargar PDF</a>
                    </div>
                @endif
                <div id="resumen">
                    @foreach($resumen as $situacion => $cantidad)
                        <span class="badge badge-light mb-2">{{ $situacion }} · {{ $cantidad }}</span>
                    @endforeach
                </div>
                <table class="table bg-white" id="consultas" style="width:100%">
                    <thead><tr>
                        @unless($personal)<th>Alumno</th><th>Ciclo</th>@endunless
                        <th>Curso</th><th>Materia</th><th>Período</th><th>Resultado</th><th>Situación</th>
                        @unless($personal)<th>Estado</th>@endunless
                        <th>Acciones</th>
                    </tr></thead>
                    <tbody>
                    @foreach($filas as $fila)
                        <tr>
                            @unless($personal)<td>{{ $fila['alumno'] }}</td><td>{{ $fila['ciclo'] }}</td>@endunless
                            <td>{{ $fila['curso'] }}</td>
                            <td>{{ $fila['materia'] }}</td>
                            <td>{{ $fila['periodo'] }}</td>
                            <td>{{ $fila['nota'] ?? '—' }}</td>
                            <td>@include('school.badge-consulta', ['texto'=>$fila['situacion']])</td>
                            @unless($personal)
                                <td>@include('school.badge-consulta', ['texto'=>$fila['estado']])</td>
                            @endunless
                            <td><button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#detalle{{ $loop->index }}">Detalle</button></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @if($personal && $filas->isNotEmpty())
            @include('school.detalle-consulta', ['modal'=>'boletin', 'resultados'=>$filas, 'titulo'=>'Boletín académico'])
        @endif
        @foreach($filas as $fila)
            @include('school.detalle-consulta', ['modal'=>'detalle'.$loop->index, 'resultados'=>collect([$fila]), 'titulo'=>'Detalle de calificaciones'])
        @endforeach
        @if($colegio)
            <div class="modal fade detalle-cierre" id="publicaciones" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content bg-white">
                        <div class="modal-header"><h5>Publicaciones y boletines</h5></div>
                        <div class="modal-body">
                            <form method="post" class="form-inline my-3">
                                @csrf
                                <input type="hidden" name="accion" value="visibilidad_cursada">
                                <label for="visible" class="mr-2">Calificaciones durante la cursada</label>
                                <select name="visible" id="visible" class="form-control mr-2">
                                    <option value="0">Ocultas</option>
                                    <option value="1" {{ $visible ? 'selected' : '' }}>Visibles</option>
                                </select>
                                <button class="btn btn-sm btn-primary">Guardar</button>
                            </form>
                            @foreach($grupos as $clave => $grupo)
                                @php($actual = $vigentes->get($clave))
                                <div class="border-top py-3">
                                    <h5>{{ $grupo['ciclo'] }} · {{ $grupo['curso'] }} · {{ $grupo['periodo'] }}</h5>
                                    @include('school.badge-consulta', ['texto'=>$grupo['estado']])
                                    @if($grupo['filas'])
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('consultas.calificaciones', ['formato'=>'boletin','grupo'=>$clave,'version'=>0]) }}">Borrador del curso</a>
                                    @endif
                                    <form method="post" class="mt-2">
                                        @csrf
                                        <input type="hidden" name="grupo" value="{{ $clave }}">
                                        <input type="hidden" name="ultimo" value="{{ $eventos->get($clave)?->last()->id ?? 0 }}">
                                        @if($actual)
                                            <textarea class="form-control mb-2" name="motivo" required maxlength="500" placeholder="Motivo de corrección o retiro"></textarea>
                                        @endif
                                        @if($grupo['cerrado'] && $grupo['filas'] && (!$actual || $actual->datos['cierres'] !== $grupo['cierres']))
                                            <button class="btn btn-sm btn-primary" name="accion" value="publicacion">{{ $actual ? 'Publicar corrección' : 'Publicar' }}</button>
                                        @endif
                                        @if($actual)
                                            <button class="btn btn-sm btn-outline-danger" name="accion" value="retiro_publicacion">Retirar</button>
                                        @endif
                                    </form>
                                </div>
                            @endforeach
                            <h5>Historial</h5>
                            @forelse($eventos->flatten()->sortByDesc('id') as $evento)
                                @php($datos = $evento->datos)
                                <div class="py-2 border-top">
                                    {{ \Carbon\Carbon::parse($evento->created_at)->format('d/m/Y H:i') }} · {{ $evento->autor }}
                                    · {{ ['publicacion'=>'Publicación','correccion_publicada'=>'Corrección','retiro_publicacion'=>'Retiro'][$evento->accion] }}
                                    · Versión {{ $datos['version'] }}
                                    @if($evento->accion !== 'retiro_publicacion')
                                        {{ $datos['curso'] }} · {{ $datos['periodo'] }}
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('consultas.calificaciones', ['formato'=>'boletin','grupo'=>$evento->grupo,'version'=>$datos['version']]) }}">PDF del curso</a>
                                    @endif
                                    <div>{{ $evento->motivo }}</div>
                                </div>
                            @empty
                                <p class="text-muted">Sin publicaciones.</p>
                            @endforelse
                        </div>
                        <div class="modal-footer"><button class="btn btn-secondary" data-dismiss="modal">Cerrar</button></div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/listados-calificaciones.js') }}"></script>
@endpush

<div class="modal fade detalle-cierre" id="{{ $modal }}" tabindex="-1" aria-labelledby="{{ $modal }}Titulo">
    <div class="modal-dialog modal-lg">
        <div class="modal-content bg-white">
            <div class="modal-header">
                <h5 class="modal-title" id="{{ $modal }}Titulo">{{ $titulo }} · {{ $resultados->first()['alumno'] }} · {{ $resultados->first()['ciclo'] }}</h5>
                <button class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                @foreach($resultados->groupBy('curso_id') as $curso)
                    <h5 class="mt-3">{{ $curso->first()['curso'] }}</h5>
                    <table class="table table-sm bg-white">
                        <thead><tr><th>Materia</th><th>Período</th><th>Resultado</th><th>Situación</th><th class="d-none d-sm-table-cell">Estado</th></tr></thead>
                        <tbody>
                        @foreach($curso as $resultado)
                            <tr>
                                <td>{{ $resultado['materia'] }}</td>
                                <td>
                                    {{ $resultado['periodo'] }}
                                    <div class="d-sm-none mt-1">@include('school.badge-consulta', ['texto'=>$resultado['estado']])</div>
                                </td>
                                <td>{{ $resultado['nota'] ?? '—' }}</td>
                                <td>@include('school.badge-consulta', ['texto'=>$resultado['situacion']])</td>
                                <td class="d-none d-sm-table-cell">@include('school.badge-consulta', ['texto'=>$resultado['estado']])</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    @foreach($curso as $resultado)
                        <h6 class="mt-3">{{ $resultado['materia'] }} · {{ $resultado['periodo'] }}</h6>
                        @if($resultado['desglose'])
                            @php($anual = !$resultado['periodo_id'])
                            <table class="table table-sm bg-white">
                                <thead><tr>
                                    <th>{{ $anual ? 'Período' : 'Evaluación' }}</th><th>Calificación</th>
                                    @if($anual)<th>Recuperatorio</th><th>Resultado</th>@endif
                                </tr></thead>
                                <tbody>
                                @foreach($resultado['desglose'] as [$nombre, $nota, $recuperatorio, $final])
                                    <tr>
                                        <td>{{ $nombre }}</td><td>{{ $nota }}</td>
                                        @if($anual)<td>{{ $recuperatorio ?? '—' }}</td><td>{{ $final ?? $nota }}</td>@endif
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        @else
                            <p class="text-muted">Sin detalle registrado.</p>
                        @endif
                    @endforeach
                @endforeach
            </div>
            <div class="modal-footer">
                @if($colegio)
                    @php($fila = $resultados->first())
                    <a class="btn btn-primary" href="{{ route('consultas.calificaciones', ['formato'=>'boletin','grupo'=>$fila['grupo'],'version'=>$fila['version'],'alumno'=>$fila['alumno_id']]) }}">Boletín PDF</a>
                @endif
                <button class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

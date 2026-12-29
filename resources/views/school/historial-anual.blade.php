<div class="modal fade detalle-cierre" id="historial" tabindex="-1" aria-labelledby="titulo-historial">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content bg-white">
            <div class="modal-header">
                <h5 id="titulo-historial" class="modal-title">Historial anual · {{ $contexto->materia }}</h5>
                <button class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body" tabindex="0">
                @php
                    $titulos = ['cierre_anual'=>'Cierre anual','reapertura_anual'=>'Reapertura','recuperatorio'=>'Recuperatorio','determinacion_anual'=>'Determinación anual'];
                    $referencia = $resumen;
                @endphp
                @forelse($detalle['historial']->reverse() as $evento)
                    @php
                        $datos = $evento->datos;
                        $indice = $detalle['versiones'][$datos['cierre'] ?? $evento->id] ?? null;
                    @endphp
                    <details class="border rounded p-2 mb-2">
                        <summary>
                            {{ \Illuminate\Support\Carbon::parse($evento->created_at)->format('d/m/Y H:i') }}
                            <span class="badge badge-{{ $evento->accion === 'reapertura_anual' ? 'warning' : 'secondary' }}">{{ $titulos[$evento->accion] }}</span>
                            @if($indice !== null) Versión {{ $indice + 1 }} @endif
                            · {{ $detalle['responsables'][$evento->usuario_id] ?? 'Sin identificar' }}
                            {{ $datos['nombre'] ?? '' }}
                        </summary>
                        @if($evento->motivo)
                            <p class="mb-0 mt-2">Motivo: {{ $evento->motivo }}</p>
                        @elseif($evento->accion === 'cierre_anual')
                            @php $referencia = $datos; @endphp
                            <table class="table table-sm table-hover mt-2">
                                <thead><tr><th>Período</th><th>Versión utilizada</th></tr></thead>
                                <tbody>
                                    @foreach($datos['versiones'] as $periodo => $cierre)
                                        @php $version = $detalle['cierres'][$periodo][$cierre] ?? null; @endphp
                                        <tr>
                                            <td>{{ collect($datos['filas'])->first()['objetivos']['p'.$periodo]['nombre'] ?? $detalle['periodos'][$periodo] ?? 'Período' }}</td>
                                            <td>{{ $version === null ? '—' : $version + 1 }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <table class="table table-sm table-hover">
                                <thead><tr><th>Alumno</th><th>Resultado</th><th>Situación</th></tr></thead>
                                <tbody>
                                    @foreach($datos['filas'] as $fila)
                                        <tr>
                                            <td>{{ $fila['nombre'] }}</td>
                                            <td>{{ $nota($fila['valor'], $datos['escala'], $datos['reglas']) }}</td>
                                            <td><span class="badge badge-{{ $situaciones[$fila['situacion']] }}">{{ $etiquetas[$fila['situacion']] }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @elseif($evento->accion === 'recuperatorio')
                            @php $escala = $referencia['filas'][$datos['alumno']]['objetivos'][$datos['clave']]['escala'] ?? $referencia['escala']; @endphp
                            <p class="my-2">{{ $datos['destino'] }} · {{ $fecha($datos['fecha']) }} · Intento {{ $datos['intento'] }}</p>
                            <table class="table table-sm">
                                <thead><tr><th>Original</th><th>Recuperatorio</th><th>Resultante</th></tr></thead>
                                <tbody><tr>
                                    @foreach(['original','valor','resultante'] as $campo)
                                        <td>{{ $nota($datos[$campo], $escala, $referencia['reglas']) }}</td>
                                    @endforeach
                                </tr></tbody>
                            </table>
                            {{ $datos['observaciones'] }}
                        @else
                            <p class="my-2">{{ $datos['justificacion'] ?: $nota($datos['concepto'] ?? $datos['integradora'], $referencia['escala'], $referencia['reglas']) }}</p>
                        @endif
                    </details>
                @empty
                    <p>Sin movimientos registrados.</p>
                @endforelse
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-dismiss="modal">Volver a resultados</button>
            </div>
        </div>
    </div>
</div>

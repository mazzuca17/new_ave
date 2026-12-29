<div class="modal fade detalle-cierre" id="{{ $accion }}" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content bg-white" method="post" action="{{ route($prefijo.$accion) }}">
            @csrf
            <input type="hidden" name="materia_ciclo" value="{{ $contexto->materia_ciclo }}">
            <input type="hidden" name="huella" value="{{ $detalle['huella'] }}">
            <div class="modal-header"><h5>{{ $titulo }}</h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">×</button></div>
            <div class="modal-body" tabindex="0">
                @if($accion === 'reapertura')
                    <label class="w-100 mt-3">Motivo<textarea class="form-control form-control-sm" name="motivo" required maxlength="500"></textarea></label>
                @else
                    <table class="table table-sm">
                        <thead><tr><th>Alumno</th><th>{{ $accion === 'cierre' ? 'Resultado' : 'Carga' }}</th></tr></thead>
                        <tbody>
                            @foreach($filas as $id => $fila)
                                @php $campo = 'filas['.$id.']' @endphp
                                <tr>
                                    <td>
                                        @if($accion !== 'cierre')
                                            <input type="checkbox" data-seleccionar-alumno="{{ $id }}" aria-label="Seleccionar {{ $fila['nombre'] }}">
                                        @endif
                                        {{ $fila['nombre'] }}
                                    </td>
                                    <td>
                                        @if($accion === 'cierre')
                                            {{ $nota($fila['valor'], $resumen['escala'], $vigentes) }}
                                            <span class="badge badge-{{ $situaciones[$fila['situacion']] }}">{{ $etiquetas[$fila['situacion']] }}</span>
                                        @else
                                            <fieldset disabled class="form-row align-items-end">
                                                @if($accion === 'recuperar')
                                                    <select class="form-control form-control-sm mb-2" name="{{ $campo }}[clave]" required aria-label="Objetivo">
                                                        <option value="">Elegí un objetivo</option>
                                                        @foreach($fila['objetivos'] as $clave => $objetivo)
                                                            <option value="{{ $clave }}">{{ $objetivo['nombre'] }} · {{ $nota($objetivo['valor'], $objetivo['escala'], $vigentes) }} {{ $objetivo['pendiente'] ? '· Pendiente' : '' }}</option>
                                                        @endforeach
                                                    </select>
                                                    <label class="col-sm-5">Fecha<input class="form-control form-control-sm" type="date" required name="{{ $campo }}[fecha]" value="{{ today()->toDateString() }}"></label>
                                                    <label class="col-sm-4">Nota o código<input class="form-control form-control-sm" name="{{ $campo }}[valor]"></label>
                                                    <label class="col-sm-3"><input type="checkbox" name="{{ $campo }}[pendiente]" value="1"> Pendiente</label>
                                                    <input class="form-control form-control-sm" name="{{ $campo }}[observaciones]" placeholder="Observaciones" maxlength="500">
                                                @else
                                                    @if($vigentes['integradora'])
                                                        <label class="col-sm-6">Integradora<input class="form-control form-control-sm" name="{{ $campo }}[integradora]" value="{{ $fila['objetivos']['integradora']['original'] ?? '' }}"></label>
                                                    @endif
                                                    @if($resumen['escala']['conceptos'] && $vigentes['conceptual'] === 'manual')
                                                        <label class="col-sm-6">Concepto
                                                            <select class="form-control form-control-sm" name="{{ $campo }}[concepto]">
                                                                <option value="">Sin determinar</option>
                                                                @foreach($resumen['escala']['conceptos'] as $concepto)
                                                                    <option value="{{ $concepto['valor'] }}" {{ $fila['concepto'] == $concepto['valor'] ? 'selected' : '' }}>{{ $concepto['label'] }}</option>
                                                                @endforeach
                                                            </select>
                                                        </label>
                                                    @endif
                                                    <label class="col-12">No evaluable por<input class="form-control form-control-sm" name="{{ $campo }}[justificacion]" maxlength="500" value="{{ $fila['justificacion'] }}"></label>
                                                @endif
                                            </fieldset>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if($accion === 'cierre')
                        <label><input type="checkbox" name="confirmar" value="1" required> Confirmo el cierre y bloqueo de los resultados anuales.</label>
                    @endif
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button class="btn btn-primary">Confirmar</button>
            </div>
        </form>
    </div>
</div>

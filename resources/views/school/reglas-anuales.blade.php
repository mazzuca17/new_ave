<div class="modal fade detalle-cierre" id="reglas" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content bg-white" action="{{ route('school.anuales.configurar') }}" method="post">
            @csrf
            <div class="modal-header"><h5>Configuración institucional</h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">×</button></div>
            <div class="modal-body">
                <div class="row pt-3">
                    @foreach(['intentos'=>'Intentos por objetivo','inicio'=>'Inicio','limite'=>'Límite','minima'=>'Mínima anual (opcional)','porcentaje'=>'Peso de la integradora (%)'] as $campo => $nombre)
                        <label class="col-md-6">{{ $nombre }}
                            <input class="form-control" name="{{ $campo }}" value="{{ $reglas[$campo] }}" type="{{ in_array($campo,['inicio','limite']) ? 'date' : 'number' }}" step="{{ $campo === 'minima' ? 'any' : '1' }}">
                        </label>
                    @endforeach
                    @foreach([
                        'criterio'=>['Criterio de recuperación',['mayor'=>'Mayor nota','ultima'=>'Última nota','promedio'=>'Promedio','minima'=>'Tope de aprobación']],
                        'metodo'=>['Promedio',['simple'=>'Simple','ponderado'=>'Ponderado']],
                        'exigencia'=>['Aprobación',['promedio'=>'Promedio','todos'=>'Todos los períodos','ambos'=>'Promedio y todos los períodos']],
                        'integradora'=>['Integradora final',[0=>'No',1=>'Sí']],
                        'decimales'=>['Decimales',[0,1,2]],
                        'redondeo'=>['Redondeo',['convencional'=>'Convencional','truncar'=>'Truncar','arriba'=>'Hacia arriba','abajo'=>'Hacia abajo']],
                        'conceptual'=>['Conceptos',['manual'=>'Manual','periodos'=>'Según aprobación de períodos']]
                    ] as $campo => [$nombre,$opciones])
                        <label class="col-md-6">{{ $nombre }}
                            <select class="form-control" name="{{ $campo }}">
                                @foreach($opciones as $valor => $etiqueta)
                                    <option value="{{ $valor }}" {{ $reglas[$campo] == $valor ? 'selected' : '' }}>{{ $etiqueta }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                    <div class="col-12">
                        <p>Pesos por orden de período. Completá uno por cada período si el promedio es ponderado.</p>
                        <div id="pesos">
                            @foreach($reglas['pesos'] ?: [''] as $peso)
                                <input class="form-control mb-2" name="pesos[]" type="number" min="0.01" max="100" step="0.01" value="{{ $peso }}" aria-label="Peso">
                            @endforeach
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" id="agregar-peso">Agregar peso</button>
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary">Guardar</button></div>
        </form>
    </div>
</div>
@push('scripts')
<script>
    $('#agregar-peso').click(function () {
        $('#pesos input:first').clone().val('').appendTo('#pesos');
    });
    $('#reglas form').submit(function () {
        $('#pesos input').prop('disabled', this.metodo.value === 'simple');
    });
</script>
@endpush

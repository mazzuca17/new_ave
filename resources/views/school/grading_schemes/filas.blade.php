@php
    $filas = array_values((array) old($grupo, $filas));
    $filas = array_map(fn ($fila) => array_filter((array) $fila, 'is_scalar'), $filas);
    $filas = array_pad($filas, 2, []);
@endphp
@foreach($filas as $indice => $fila)
    <div class="row align-items-end" data-fila>
        <label class="col-md-3">
            {{ $titulo }}
            <input class="form-control" name="{{ $grupo }}[{{ $indice }}][{{ $campo }}]" maxlength="255" required value="{{ $fila[$campo] ?? '' }}">
        </label>
        <label class="col-md-5">
            @if($grupo === 'valores')
                Etiqueta
                <input class="form-control" name="valores[{{ $indice }}][label]" maxlength="255" required value="{{ $fila['label'] ?? '' }}">
            @else
                Porcentaje
                <input class="form-control" name="ponderaciones[{{ $indice }}][porcentaje]" type="number" min="0.01" max="100" step="0.01" required value="{{ $fila['porcentaje'] ?? '' }}">
            @endif
        </label>
        @if($grupo === 'valores')
            <label class="col-md-2">
                <input type="hidden" name="valores[{{ $indice }}][aprueba]" value="0">
                <input type="checkbox" name="valores[{{ $indice }}][aprueba]" value="1" {{ !empty($fila['aprueba']) ? 'checked' : '' }}>
                Aprueba
            </label>
        @endif
        <div class="col-md-2 mb-2">
            <button type="button" class="btn btn-outline-danger btn-sm" data-quitar>Quitar</button>
        </div>
    </div>
@endforeach
<button type="button" class="btn btn-secondary btn-sm mt-2 mb-3" data-agregar>{{ $accion }}</button>

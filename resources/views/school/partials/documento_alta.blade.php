<div class="form-group form-group-default">
    <label for="numero_documento">Número de documento</label>
    <input type="text" class="form-control" id="numero_documento" name="numero_documento" value="{{ old('numero_documento') }}" maxlength="255" required>
    @error('numero_documento')
        <span class="invalid-feedback d-block">{{ $message }}</span>
    @enderror
</div>
<div class="form-group form-group-default">
    <label for="tipo_documento">Tipo de documento</label>
    <select class="form-control" id="tipo_documento" name="tipo_documento" required>
        <option value="">Seleccione el tipo</option>
        @foreach (['dni' => 'DNI', 'pasaporte' => 'Pasaporte', 'cedula' => 'Cédula', 'otro' => 'Otro'] as $tipo => $etiqueta)
            <option value="{{ $tipo }}" {{ old('tipo_documento') === $tipo ? 'selected' : '' }}>{{ $etiqueta }}</option>
        @endforeach
    </select>
    @error('tipo_documento')
        <span class="invalid-feedback d-block">{{ $message }}</span>
    @enderror
</div>
<div class="form-group form-group-default">
    <label for="pais_documento">País de emisión (código de dos letras)</label>
    <input type="text" class="form-control" id="pais_documento" name="pais_documento" value="{{ old('pais_documento') }}" minlength="2" maxlength="2" required>
    @error('pais_documento')
        <span class="invalid-feedback d-block">{{ $message }}</span>
    @enderror
</div>

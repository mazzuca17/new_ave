<p class="text-muted">Los datos personales y las credenciales son globales. Su modificación requiere autorización de la persona titular.</p>
<div class="row">
    @foreach (['name' => 'Nombre', 'last_name' => 'Apellido', 'email' => 'Email', 'numero_documento' => 'Número de documento', 'tipo_documento' => 'Tipo de documento', 'pais_documento' => 'País de emisión', 'fecha_nacimiento' => 'Fecha de nacimiento', 'genero' => 'Género', 'direccion' => 'Dirección', 'telefono' => 'Teléfono', 'nacionalidad' => 'Nacionalidad'] as $campo => $etiqueta)
        <div class="col-md-6">
            <div class="form-group form-group-default">
                <label for="dato-personal-{{ $campo }}">{{ $etiqueta }}</label>
                <input id="dato-personal-{{ $campo }}" type="text" class="form-control-plaintext" value="{{ $usuario->$campo ?? (in_array($campo, ['tipo_documento', 'pais_documento']) && $usuario->numero_documento ? 'Pendiente de clasificación' : '') }}" readonly>
            </div>
        </div>
    @endforeach
</div>

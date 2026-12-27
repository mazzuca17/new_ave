<form class="card mb-0" id="esquema" method="POST" action="{{ $esquema->exists ? route('school.grading_schemes.update', $esquema) : route('school.grading_schemes.store') }}">
    @csrf
    @include('invitaciones.contexto')
    @if($esquema->exists)
        @method('PUT')
    @endif
    <div class="card-body">
        <div class="form-group">
            <label for="nombre">Nombre</label>
            <input class="form-control" id="nombre" name="name" maxlength="255" required value="{{ old('name', $esquema->name) }}">
        </div>
        <div class="form-group">
            <label for="escala">Escala</label>
            <select class="form-control" id="escala" name="escala">
                <option value="numerica">Numérica</option>
                <option value="conceptual" {{ old('escala', $esquema->use_letter_range ? 'conceptual' : '') === 'conceptual' ? 'selected' : '' }}>Conceptual</option>
            </select>
        </div>
        <fieldset class="row" data-escala="numerica">
            @foreach(['min_grade' => 'Mínimo', 'max_grade' => 'Máximo', 'passing_grade' => 'Nota de aprobación'] as $campo => $etiqueta)
                <div class="form-group col-md-4">
                    <label for="{{ $campo }}">{{ $etiqueta }}</label>
                    <input class="form-control" id="{{ $campo }}" name="{{ $campo }}" type="number" step="0.01" required value="{{ old($campo, $esquema->$campo) }}">
                </div>
            @endforeach
        </fieldset>
        <fieldset data-escala="conceptual">
            @include('school.grading_schemes.filas', [
                'grupo' => 'valores', 'campo' => 'valor', 'titulo' => 'Valor',
                'filas' => $esquema->detalles->where('status', 'activo')->values()->toArray(),
                'accion' => 'Agregar valor',
            ])
        </fieldset>
        <div class="form-group">
            <label for="modalidad">Promedio</label>
            <select class="form-control" id="modalidad" name="modalidad">
                <option value="simple">Simple</option>
                <option value="ponderado" {{ old('modalidad', $esquema->modalidad) === 'ponderado' ? 'selected' : '' }}>Ponderado</option>
            </select>
        </div>
        <fieldset data-modalidad="ponderado">
            <p>Los porcentajes deben sumar 100 %.</p>
            @include('school.grading_schemes.filas', [
                'grupo' => 'ponderaciones', 'campo' => 'nombre', 'titulo' => 'Componente',
                'filas' => $esquema->ponderaciones, 'accion' => 'Agregar componente',
            ])
        </fieldset>
    </div>
    <div class="card-action">
        <button type="submit" class="btn btn-primary mr-2">Guardar</button>
        <a class="btn btn-secondary" @if(request()->ajax()) data-dismiss="modal" @endif href="{{ route('school.grading_schemes.index') }}">Cancelar</a>
    </div>
</form>

@php
    $seleccion = array_map('strval', array_filter((array) old('to', $seleccionInicial ?? ($borrador ? $borrador->recipients->pluck('recipient_id')->all() : [])), 'is_scalar'));
    $rol = app(\App\Services\InstitutionContextService::class)->rolActivo(auth()->user());
    $grupos = [
        'Colegio' => ['0' => 'Todos los usuarios autorizados', 'role:Padre' => 'Todos los padres', 'role:Alumno' => 'Todos los alumnos', 'role:Docente' => 'Todos los docentes'],
        'Docente' => ['role:Alumno' => 'Todos los alumnos autorizados'],
        'Alumno' => ['role:Docente' => 'Todos los docentes autorizados'],
    ][$rol] ?? [];
    $personas = $users->map(function ($usuario) {
        return [
            'valor' => (string) $usuario->id,
            'nombre' => trim($usuario->last_name . ' ' . $usuario->name),
            'roles' => $usuario->roles->pluck('name')->implode(', '),
            'avatar' => $usuario->image_profile ? asset('storage/' . $usuario->image_profile) : null,
            'iniciales' => mb_strtoupper(mb_substr($usuario->name, 0, 1) . mb_substr($usuario->last_name ?? '', 0, 1)),
        ];
    })->values();
    $gruposDisponibles = $gruposPersonalizados ?? collect($grupos)->map(function ($nombre, $valor) use ($users) {
        $integrantes = (string) $valor === '0' ? $users : $users->filter(function ($usuario) use ($valor) {
            return $usuario->roles->contains('name', substr($valor, 5));
        });
        return ['valor' => (string) $valor, 'nombre' => $nombre, 'integrantes' => $integrantes->pluck('id')->map(function ($id) { return (string) $id; })->values()];
    })->filter(function ($grupo) {
        return $grupo['integrantes']->isNotEmpty();
    })->values();
    $datosDestinatarios = ['personas' => $personas, 'grupos' => $gruposDisponibles];
@endphp
<fieldset class="form-group" id="selector-destinatarios">
    <legend class="h6 font-weight-bold">Destinatarios</legend>
    <div class="position-relative">
        <div id="campo-destinatarios" class="form-control d-flex flex-wrap align-items-center">
            <div id="etiquetas-destinatarios" class="d-flex flex-wrap"></div>
            <label for="buscar-destinatarios" class="sr-only">Buscar destinatarios</label>
            <input type="search" id="buscar-destinatarios" placeholder="Buscar por nombre o rol" autocomplete="off"
                role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="resultados-destinatarios">
        </div>
        <div id="desplegable-destinatarios" class="border rounded bg-white shadow-sm" hidden>
            <div id="resultados-destinatarios" role="listbox" aria-label="Destinatarios disponibles"></div>
            <p id="sin-destinatarios" class="text-muted text-center p-2 mb-0" hidden>No hay destinatarios disponibles.</p>
            <div id="paginas-destinatarios" class="border-top p-2" hidden>
                <div class="d-flex justify-content-between align-items-center">
                    <button type="button" class="btn btn-light btn-sm" id="destinatarios-anterior">Anterior</button>
                    <small id="pagina-destinatarios" class="text-muted" aria-live="polite"></small>
                    <button type="button" class="btn btn-light btn-sm" id="destinatarios-siguiente">Siguiente</button>
                </div>
            </div>
        </div>
    </div>
    @if ($gruposDisponibles->isNotEmpty())
        <div class="mt-2">
            <label for="grupo-destinatarios">Agregar grupo de destinatarios</label>
            <select id="grupo-destinatarios" class="form-control">
                <option value="">Seleccioná un grupo</option>
                @foreach ($gruposDisponibles as $grupo)
                    <option value="{{ $grupo['valor'] }}">{{ $grupo['nombre'] }} ({{ count($grupo['integrantes']) }})</option>
                @endforeach
            </select>
        </div>
        <div id="etiquetas-grupos" class="d-flex flex-wrap mt-2"></div>
    @endif
    <div id="valores-destinatarios">
        @foreach (array_unique($seleccion) as $valor)
            @if ($personas->contains('valor', $valor) || $gruposDisponibles->contains('valor', $valor))
                <input type="hidden" name="to[]" value="{{ $valor }}">
            @endif
        @endforeach
    </div>
    <small id="cantidad-destinatarios" class="form-text text-muted" aria-live="polite">Seleccioná uno o varios destinatarios autorizados.</small>
    <script type="application/json" id="datos-destinatarios">@json($datosDestinatarios)</script>
</fieldset>
<script src="{{ asset('js/mensajeria-destinatarios.js') }}" defer></script>

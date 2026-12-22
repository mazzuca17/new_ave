<form method="GET" class="form-row align-items-center mb-3">
    <div class="col-12 col-md mb-2">
        <label class="sr-only" for="q">Buscar mensajes</label>
        <input class="form-control" id="q" name="q" value="{{ request('q') }}" placeholder="Buscar mensajes">
    </div>
    @if ($recibidos)
        <div class="col-12 col-md-auto mb-2">
            <label class="sr-only" for="read">Estado de lectura</label>
            <select class="form-control" id="read" name="read">
                <option value="">Todos</option>
                <option value="0" {{ request('read') === '0' ? 'selected' : '' }}>Sin leer</option>
                <option value="1" {{ request('read') === '1' ? 'selected' : '' }}>Leídos</option>
            </select>
        </div>
    @endif
    <div class="col-12 col-md-auto mb-2">
        <div class="form-check">
            <label class="form-check-label"><input type="checkbox" name="attachments" value="1" {{ request()->boolean('attachments') ? 'checked' : '' }}> Con adjuntos</label>
        </div>
    </div>
    <div class="col-12 col-md-auto mb-2"><button class="btn btn-secondary">Buscar</button></div>
</form>

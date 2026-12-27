<div class="modal fade" id="periodo" tabindex="-1" role="dialog" aria-labelledby="tituloPeriodo"
     data-recuperar="{{ $recuperar ? '1' : '0' }}">
    <div class="modal-dialog" role="document">
        <form class="modal-content" method="POST" action="{{ route('school.academic_periods.store') }}">
            @csrf
            @include('invitaciones.contexto')
            <input type="hidden" name="academic_years_id" value="{{ $ciclo->id }}">
            <input type="hidden" name="periodo_id" value="{{ old('periodo_id') }}" disabled>
            <input type="hidden" name="_method" value="PUT" disabled>
            <div class="modal-header">
                <h5 class="modal-title" id="tituloPeriodo">Nuevo período</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body">
                <p>{{ $ciclo->name }} · {{ date('d/m/Y', strtotime($ciclo->start_date)) }} al {{ date('d/m/Y', strtotime($ciclo->end_date)) }}</p>
                @if($recuperar)
                    @include('partials.mensajes')
                @endif
                <label class="d-block mb-3">
                    Nombre
                    <input class="form-control" name="name" maxlength="255" required value="{{ old('name') }}">
                </label>
                <label class="d-block mb-3">
                    Orden
                    <input class="form-control" name="orden" type="number" min="1" required value="{{ old('orden') }}">
                </label>
                @foreach(['start_date' => 'Fecha de inicio', 'end_date' => 'Fecha de finalización'] as $campo => $etiqueta)
                    <label class="d-block mb-3">
                        {{ $etiqueta }}
                        <input class="form-control" type="date" name="{{ $campo }}" min="{{ $ciclo->start_date }}" max="{{ $ciclo->end_date }}" required value="{{ old($campo) }}">
                    </label>
                @endforeach
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button class="btn btn-primary">Guardar período</button>
            </div>
        </form>
    </div>
</div>

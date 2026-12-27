<div class="d-flex align-items-center">
    @if($esquema->activo)
        <a class="btn btn-sm btn-primary mr-2" data-esquema="Editar esquema" href="{{ route('school.grading_schemes.edit', $esquema) }}">Editar</a>
    @endif
    <form method="POST" action="{{ route($esquema->activo ? 'school.grading_schemes.destroy' : 'school.grading_schemes.reactivar', $esquema) }}"
          @if($esquema->activo) onsubmit="return confirm('¿Querés desactivar este esquema de calificación?')" @endif>
        @csrf
        @method($esquema->activo ? 'DELETE' : 'PATCH')
        @include('invitaciones.contexto')
        <button class="btn btn-sm {{ $esquema->activo ? 'btn-outline-danger' : 'btn-outline-success' }}">
            {{ $esquema->activo ? 'Desactivar' : 'Reactivar' }}
        </button>
    </form>
</div>

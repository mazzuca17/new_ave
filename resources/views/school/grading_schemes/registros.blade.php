@foreach($esquemas as $esquema)
    <tr>
        <td class="text-break">{{ $esquema->name }}</td>
        <td>{{ $esquema->use_letter_range ? 'Conceptual' : 'Numérica' }}</td>
        <td class="text-break">
            @if($esquema->use_letter_range)
                {{ $esquema->detalles->where('status', 'activo')->pluck('valor')->implode(', ') }}
            @else
                {{ $esquema->min_grade }} a {{ $esquema->max_grade }}
            @endif
        </td>
        <td>{{ ucfirst($esquema->modalidad) }}</td>
        <td><span class="badge {{ $esquema->activo ? 'badge-success' : 'badge-secondary' }}">{{ $esquema->activo ? 'Activo' : 'Inactivo' }}</span></td>
        <td>
            <div class="d-flex align-items-center text-nowrap">
                <a class="btn btn-sm btn-outline-primary mr-2" data-esquema="Detalle del esquema" href="{{ route('school.grading_schemes.show', $esquema) }}">Ver detalle</a>
                @include('school.grading_schemes.acciones')
            </div>
        </td>
    </tr>
@endforeach

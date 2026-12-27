<div class="card mb-0">
    <div class="card-body text-break">
        <h5>{{ $esquema->name }} · {{ $esquema->activo ? 'Activo' : 'Inactivo' }}</h5>
        @if($esquema->use_letter_range)
            <p>Escala conceptual</p>
            <ul>
                @foreach($esquema->detalles->where('status', 'activo') as $detalle)
                    <li>{{ $detalle->valor }} — {{ $detalle->label }}</li>
                @endforeach
            </ul>
        @else
            <p>Escala numérica de {{ $esquema->min_grade }} a {{ $esquema->max_grade }}. Aprobación desde {{ $esquema->passing_grade }}.</p>
        @endif
        <p>Promedio {{ $esquema->modalidad }}</p>
        @if($esquema->ponderaciones)
            <ul>
                @foreach($esquema->ponderaciones as $componente)
                    <li>{{ $componente['nombre'] }} · {{ $componente['porcentaje'] }} %</li>
                @endforeach
            </ul>
        @endif
    </div>
</div>

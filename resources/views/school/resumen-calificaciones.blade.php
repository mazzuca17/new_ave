@if($resumen['reglas'] || $resumen['pendientes'] || $resumen['incompletos'] || !$resumen['total'])
    <div class="alert alert-warning">
        {{ $resumen['pendientes'] }} notas pendientes · {{ $resumen['incompletos'] }} resultados incompletos.
        @if($resumen['reglas']) Hay reglas académicas pendientes de regularización. @endif
        @if(!$resumen['total']) Sin alumnos matriculados. @endif
        @if(!$resumen['permitido']) La política institucional impide el cierre. @endif
    </div>
@endif
<div>
    @php
        $situacionesResumen = [
            'aprobado' => ['success', 'Aprobado'],
            'no_aprobado' => ['danger', 'No aprobado'],
            'pendiente' => ['warning', 'Pendiente de calificación'],
            'ausente' => ['secondary', 'Ausente'],
            'no_evaluable' => ['info', 'No evaluable'],
        ];
    @endphp
    <table class="table bg-white resumen-calificaciones" style="width:100%">
        <thead><tr><th>Alumno</th><th>Resultado</th><th>Situación</th></tr></thead>
        <tbody>
        @foreach($resumen['filas'] as $alumno)
            <tr>
                <td>{{ $alumno['nombre'] }}</td>
                <td>{{ $alumno['resultado']['concepto']['label'] ?? $alumno['resultado']['promedio'] ?? '—' }}</td>
                <td>
                    @php($situacion = $alumno['resultado']['situacion'])
                    <span class="badge badge-{{ $situacionesResumen[$situacion][0] ?? 'secondary' }}">
                        {{ $situacionesResumen[$situacion][1] ?? ucfirst(str_replace('_', ' ', $situacion)) }}
                    </span>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>

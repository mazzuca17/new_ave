<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
@page { margin: 98pt 36pt 48pt; }
body { font: 9pt "DejaVu Sans"; color: #222; }
header { position: fixed; top: -78pt; width: 100%; border-bottom: 1pt solid #aaa; padding-bottom: 7pt; }
img { float: right; height: 38pt; max-width: 85pt; }
h1 { font-size: 13pt; margin: 0 0 5pt; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
td, th { padding: 5pt; border: 1pt solid #ccc; text-align: left; vertical-align: top; overflow-wrap: break-word; }
th { background: #eee; }
</style>
</head>
<body>
@php
    $primero = $filas->first();
    $publicado = $boletin && $primero['version'];
    $logo = $publicado ? $primero['logo'] : \App\Services\BoletinesPdfService::logo($institucion);
@endphp
<header>
    @if($logo)<img src="{{ $logo }}" alt="">@endif
    <h1>{{ $publicado ? $primero['institucion'] : $institucion->name }}</h1>
    {{ $boletin ? 'Boletín académico' : 'Informe de rendimiento' }}{{ $consolidado ? ' consolidado' : '' }}{{ $boletin && !$publicado ? ' · Borrador' : '' }} · Emisión {{ now()->format('d/m/Y') }}
</header>
@unless($boletin)
    <p>Resultados por situación
    @foreach($filas->countBy('situacion') as $situacion => $cantidad)
        · {{ $situacion }} ({{ $cantidad }})
    @endforeach
    </p>
@endunless
@foreach($filas->groupBy(fn ($fila) => $fila['alumno_id'].'-'.$fila['curso_id']) as $resultados)
    @if($boletin && !$consolidado && !$loop->first)<div style="page-break-before: always"></div>@endif
    @php($fila = $resultados->first())
    <table>
        <thead>
            <tr><th colspan="4">{{ $fila['alumno'] }} · {{ $fila['curso'] }} · {{ $fila['ciclo'] }}</th></tr>
            <tr><th width="30%">Período y estado</th><th width="32%">Materia</th><th width="15%">Resultado</th><th width="23%">Situación</th></tr>
        </thead>
        <tbody>
        @foreach($resultados as $fila)
            <tr>
                <td>{{ $fila['periodo'] }} · {{ $fila['estado'] }}</td>
                <td>{{ $fila['materia'] }}</td>
                <td>{{ $fila['nota'] ?? '—' }}</td>
                <td>{{ $fila['situacion'] }}</td>
            </tr>
            @foreach($fila['desglose'] as [$nombre, $nota, $recuperatorio, $final])
                <tr>
                    <td colspan="2">{{ $fila['periodo_id'] ? 'Evaluación' : 'Período' }} · {{ $nombre }}</td>
                    <td>{{ $nota }}</td>
                    <td>{{ $recuperatorio ?? '—' }}{{ $final ? ' · '.$final : '' }}</td>
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
@endforeach
</body>
</html>

<?php

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;

if (DB::connection()->getDatabaseName() !== 'ave') { throw new RuntimeException('Base inesperada.'); }
$archivo = storage_path('app/private/QA-AVE01307-integridad.json');
$actual = [];
foreach (DB::select('SHOW TABLES') as $tabla) {
    $nombre = array_values((array) $tabla)[0];
    foreach (DB::table($nombre)->get() as $fila) {
        $datos = (array) $fila;
        $clave = isset($datos['id']) ? (string) $datos['id'] : hash('sha256', json_encode($datos));
        $actual[$nombre][$clave] = hash('sha256', json_encode($datos));
    }
    $actual[$nombre] = $actual[$nombre] ?? [];
}
if (($argv[1] ?? '') === 'antes') {
    if (file_exists($archivo)) { throw new RuntimeException('Ya existe la referencia inicial.'); }
    file_put_contents($archivo, json_encode($actual));
    echo 'Referencia guardada: '.count($actual).' tablas.'.PHP_EOL;
} else {
    $antes = json_decode(file_get_contents($archivo), true);
    $alteradas = $agregadas = [];
    foreach ($antes as $tabla => $filas) {
        foreach ($filas as $clave => $hash) {
            if (($actual[$tabla][$clave] ?? null) !== $hash) { $alteradas[$tabla][] = $clave; }
        }
        $cantidad = count(array_diff_key($actual[$tabla], $filas));
        if ($cantidad) { $agregadas[$tabla] = $cantidad; }
    }
    echo json_encode(['filas_previas_alteradas' => $alteradas, 'filas_agregadas' => $agregadas], JSON_PRETTY_PRINT).PHP_EOL;
}
if (($argv[1] ?? '') === 'antes') {
    foreach (['subject_teacher', 'subject_schedules'] as $tabla) {
        echo $tabla.': '.json_encode(DB::select('SHOW COLUMNS FROM '.$tabla)).PHP_EOL;
    }
}

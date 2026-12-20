<?php

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use App\Services\InstitutionContextService;
use Illuminate\Support\Facades\DB;

if (DB::connection()->getDatabaseName() !== 'ave') { throw new RuntimeException('Base inesperada.'); }
$consultas = [];
$medir = false;
DB::listen(function ($consulta) use (&$consultas, &$medir) {
    if ($medir) { $consultas[$consulta->sql] = ($consultas[$consulta->sql] ?? 0) + 1; }
});
foreach (['admin-a', 'responsable'] as $nombre) {
    $usuario = User::where('email', 'qa-ave01307-'.$nombre.'@example.test')->sole();
    $consultas = [];
    $medir = true;
    $contextos = app(InstitutionContextService::class)->contextosValidos($usuario);
    $medir = false;
    echo json_encode(['cuenta' => 'QA-AVE01307 '.$nombre, 'contextos' => $contextos->count(),
        'consultas' => array_sum($consultas), 'repetidas' => array_filter($consultas, function ($cantidad) { return $cantidad > 1; })],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
}

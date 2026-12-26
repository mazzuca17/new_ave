<?php

require __DIR__.'/../../vendor/autoload.php';

use App\Models\ChatConversacion;
use App\Models\ChatMensaje;
use App\Models\User;
use App\Services\InstitutionContextService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\CreatesApplication;

class ChatConcurrencia extends TestCase
{
    use CreatesApplication;

    public function iniciar(): void
    {
        parent::setUp();
        if (getenv('AVE_CHAT_TEST_AISLADO') !== '1' || !app()->environment('testing')
            || DB::connection()->getDatabaseName() !== 'ave' || DB::connection()->getDriverName() !== 'mysql'
            || config('database.connections.mysql.host') !== '127.0.0.1') {
            throw new RuntimeException('La prueba requiere MySQL aislado y datos ficticios QA.');
        }
        $servidor = DB::selectOne('SELECT @@port AS puerto, @@datadir AS directorio');
        if ((int) $servidor->puerto === 3306 || (int) $servidor->puerto !== (int) config('database.connections.mysql.port')
            || stripos(str_replace('\\', '/', $servidor->directorio), str_replace('\\', '/', sys_get_temp_dir()).'/ave-chat-') !== 0) {
            throw new RuntimeException('La instancia de MySQL no corresponde al directorio temporal del chat.');
        }
    }

    public function participante(string $cuenta): array
    {
        $usuario = User::where('email', $cuenta.'@example.test')->where('numero_documento', strtoupper('QA-'.$cuenta))->sole();
        $contexto = app(InstitutionContextService::class)->contextosValidos($usuario)->first(function ($contexto) {
            return \App\Models\Schools::whereKey($contexto['school_id'])->where('name', 'AVE012 Colegio A')
                ->where('description', 'Institución ficticia AVE-012')->exists();
        });
        if (!$contexto) {
            throw new RuntimeException('Falta el contexto QA A.');
        }
        return [$usuario, $contexto];
    }

    public function solicitar(string $cuenta, string $ruta, array $datos, float $inicio): int
    {
        [$usuario, $contexto] = $this->participante($cuenta);
        $this->actingAs($usuario);
        app(InstitutionContextService::class)->establecer($contexto);
        $this->withSession(session()->all());
        $datos['context_token'] = session(InstitutionContextService::SESSION_TOKEN);
        while (microtime(true) < $inicio) {
            usleep(10000);
        }
        return $this->postJson($ruta, $datos)->assertOk()->json('id');
    }
}

$prueba = new ChatConcurrencia('iniciar');
$prueba->iniciar();
if (($argv[1] ?? '') === 'solicitar') {
    echo $prueba->solicitar($argv[2], $argv[3], json_decode($argv[4], true, 512, JSON_THROW_ON_ERROR), (float) $argv[5]);
    exit;
}

function simultaneas(array $solicitudes): array
{
    $procesos = [];
    $inicio = (string) (microtime(true) + 2);
    foreach ($solicitudes as [$cuenta, $ruta, $datos]) {
        $proceso = proc_open([PHP_BINARY, __FILE__, 'solicitar', $cuenta, $ruta, json_encode($datos), $inicio],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canales);
        if (!is_resource($proceso)) {
            throw new RuntimeException('No se pudo iniciar el proceso concurrente.');
        }
        fclose($canales[0]);
        $procesos[] = [$proceso, $canales];
    }
    $ids = [];
    foreach ($procesos as [$proceso, $canales]) {
        $salida = trim(stream_get_contents($canales[1]));
        $error = stream_get_contents($canales[2]);
        fclose($canales[1]);
        fclose($canales[2]);
        if (proc_close($proceso) !== 0 || !ctype_digit($salida)) {
            throw new RuntimeException('Falló la solicitud concurrente: '.$error.$salida);
        }
        $ids[] = (int) $salida;
    }
    if (count(array_unique($ids)) !== 1) {
        throw new RuntimeException('Se generaron identificadores distintos.');
    }
    return $ids;
}

[, $docente] = $prueba->participante('docente.multi');
[, $alumno] = $prueba->participante('alumno.a');
$conversaciones = ChatConversacion::where('school_id', $docente['school_id'])
    ->where('participante_a', min($docente['role_period_id'], $alumno['role_period_id']))
    ->where('participante_b', max($docente['role_period_id'], $alumno['role_period_id']));
if ($conversaciones->exists()) {
    throw new RuntimeException('La prueba de creación requiere una pareja sin conversación previa en la instancia descartable.');
}
[$id] = simultaneas([
    ['docente.multi', '/chat/conversaciones', ['destinatario' => $alumno['role_period_id']]],
    ['alumno.a', '/chat/conversaciones', ['destinatario' => $docente['role_period_id']]],
]);
$datos = ['contenido' => 'Prueba ficticia concurrente', 'envio_id' => (string) Str::uuid()];
[$mensaje] = simultaneas([
    ['docente.multi', '/chat/'.$id.'/mensajes', $datos],
    ['docente.multi', '/chat/'.$id.'/mensajes', $datos],
]);
if ($conversaciones->count() !== 1 || ChatMensaje::where('conversacion_id', $id)->where('envio_id', $datos['envio_id'])->count() !== 1) {
    throw new RuntimeException('MySQL contiene registros duplicados.');
}
echo 'Conversación única '.$id.', mensaje único '.$mensaje.PHP_EOL;

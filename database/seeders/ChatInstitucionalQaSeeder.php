<?php

namespace Database\Seeders;

use App\Models\ChatConversacion;
use App\Models\Schools;
use App\Models\User;
use App\Services\AdjuntosInstitucionalesService;
use App\Services\ChatInstitucionalService;
use App\Services\InstitutionContextService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class ChatInstitucionalQaSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local') || DB::connection()->getDriverName() !== 'mysql'
            || DB::connection()->getDatabaseName() !== 'ave'
            || !in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)
            || !Schema::hasTable('chat_conversaciones')) {
            throw new RuntimeException('Chat QA requiere el esquema local de AVE.');
        }

        $colegio = $this->cuenta('colegio.multi');
        app(AdjuntosInstitucionalesService::class)->transaccion(function ($archivos) use ($colegio) {
            foreach (['A', 'B'] as $letra) {
                $escuela = Schools::where('name', 'AVE012 Colegio '.$letra)->where('description', 'Institución ficticia AVE-012')
                    ->where('user_id', $colegio->id)->lockForUpdate()->sole();
                $origen = $this->periodo($colegio, $escuela->id, 'Colegio');
                $destinos = ['docente.multi' => 'Docente', 'alumno.'.strtolower($letra) => 'Alumno'];
                if ($letra === 'A') {
                    $destinos['padre.activo'] = 'Padre';
                }
                foreach ($destinos as $cuenta => $rol) {
                    $destino = $this->periodo($this->cuenta($cuenta), $escuela->id, $rol);
                    if (!app(ChatInstitucionalService::class)->autorizado($colegio, $origen, \App\Models\SchoolUserRolePeriod::findOrFail($destino['role_period_id']))) {
                        throw new RuntimeException('La relación QA del chat no está autorizada.');
                    }
                    $pareja = [$origen['role_period_id'], $destino['role_period_id']];
                    sort($pareja, SORT_NUMERIC);
                    $conversacion = ChatConversacion::firstOrCreate(['school_id' => $escuela->id, 'participante_a' => $pareja[0], 'participante_b' => $pareja[1]]);
                    if (!$conversacion->wasRecentlyCreated) {
                        continue;
                    }
                    $cantidad = $rol === 'Docente' ? 35 : 4;
                    for ($numero = 1; $numero <= $cantidad; $numero++) {
                        $mensaje = $conversacion->mensajes()->create([
                            'remitente' => $numero % 2 ? $origen['role_period_id'] : $destino['role_period_id'],
                            'contenido' => 'QA Chat '.$letra.' · '.$rol.' · Mensaje ficticio '.$numero,
                            'envio_id' => (string) Str::uuid(),
                            'leido_at' => $numero < $cantidad - 1 ? now() : null,
                        ]);
                        if ($numero === $cantidad - 1) {
                            $imagen = UploadedFile::fake()->image('qa-chat-'.$letra.'.png', 480, 240);
                            $mensaje->adjuntos()->create(['file_path' => $archivos->guardar($imagen, 'chat'), 'file_name' => $imagen->getClientOriginalName(), 'mime_type' => 'image/png']);
                        }
                        if ($numero === $cantidad) {
                            $archivo = UploadedFile::fake()->createWithContent('qa-chat-'.$letra.'.txt', 'Documento ficticio QA '.$letra);
                            $mensaje->adjuntos()->create(['file_path' => $archivos->guardar($archivo, 'chat'), 'file_name' => $archivo->getClientOriginalName(), 'mime_type' => 'text/plain']);
                        }
                    }
                }
            }
        });
    }

    private function cuenta(string $nombre): User
    {
        return User::where('email', $nombre.'@example.test')->where('numero_documento', strtoupper('QA-'.$nombre))
            ->where('last_name', 'Prueba')->sole();
    }

    private function periodo(User $usuario, int $escuela, string $rol): array
    {
        $contexto = app(InstitutionContextService::class)->contextosValidos($usuario)->first(function ($contexto) use ($escuela, $rol) {
            return $contexto['school_id'] === $escuela && $contexto['role']->name === $rol;
        });
        if (!$contexto) {
            throw new RuntimeException('La cuenta QA no tiene el contexto vigente requerido.');
        }
        return $contexto;
    }
}

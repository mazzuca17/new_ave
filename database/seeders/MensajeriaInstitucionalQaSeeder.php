<?php

namespace Database\Seeders;

use App\Models\Emails;
use App\Models\Schools;
use App\Models\User;
use App\Services\AdjuntosInstitucionalesService;
use App\Services\InstitutionContextService;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class MensajeriaInstitucionalQaSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local') || DB::connection()->getDriverName() !== 'mysql'
            || DB::connection()->getDatabaseName() !== 'ave'
            || !in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)
            || !Schema::hasTable('emails') || !Schema::hasTable('emails_recipients')
            || !Schema::hasTable('emails_attachments') || !Schema::hasColumn('emails', 'is_draft')) {
            throw new RuntimeException('La mensajería QA requiere el esquema local de AVE.');
        }

        app(AdjuntosInstitucionalesService::class)->transaccion(function ($archivos) {
            $colegio = $this->cuenta('colegio.multi');
            $docente = $this->cuenta('docente.multi');
            $contextos = app(InstitutionContextService::class);
            foreach (['A', 'B'] as $letra) {
                $escuela = Schools::where('name', 'AVE012 Colegio '.$letra)
                    ->where('description', 'Institución ficticia AVE-012')->where('user_id', $colegio->id)->sole();
                $alumno = $this->cuenta('alumno.'.strtolower($letra));
                $destinatarios = collect([$docente, $alumno]);
                if ($letra === 'A') { $destinatarios->push($this->cuenta('padre.activo')); }
                foreach ($destinatarios->concat([$colegio]) as $usuario) {
                    if ($contextos->esSuperadmin($usuario) || !$contextos->contextosValidos($usuario)->contains('school_id', $escuela->id)) {
                        throw new RuntimeException('Los perfiles QA deben estar vigentes en su institución.');
                    }
                }
                for ($numero = 1; $numero <= 12; $numero++) {
                    $asunto = 'QA Mensajería '.$letra.' '.str_pad($numero, 2, '0', STR_PAD_LEFT);
                    $mensaje = Emails::firstOrCreate(['school_id' => $escuela->id, 'sender_id' => $colegio->id, 'subject' => $asunto],
                        ['body' => 'Contenido ficticio para probar bandejas, búsqueda y paginación.']);
                    if ($mensaje->wasRecentlyCreated) {
                        foreach ($destinatarios as $destino) {
                            $mensaje->recipients()->create(['recipient_id' => $destino->id, 'is_read' => $numero % 2 === 0,
                                'read_at' => $numero % 2 === 0 ? now() : null]);
                        }
                    }
                }
                $borrador = $this->mensaje($escuela, $colegio, $docente, 'QA Mensajería borrador '.$letra,
                    'Borrador ficticio para revisar antes de enviar.', true);
                $respuesta = $this->mensaje($escuela, $docente, $colegio, 'Re: QA Mensajería '.$letra.' 01',
                    'Respuesta ficticia del docente al Colegio.');
                $imagen = $this->mensaje($escuela, $colegio, $docente, 'QA Mensajería imagen '.$letra,
                    'Imagen ficticia para verificar la vista previa y la descarga.');
                $this->imagen($imagen, $archivos, $letra);
                $this->command->info('Borrador '.$borrador->id.', respuesta '.$respuesta->id.', imagen '.$imagen->id.'.');
                $this->command->info('Mensajería QA disponible en institución '.$letra.' ('.$escuela->id.').');
            }
        });
    }

    private function mensaje(Schools $escuela, User $remitente, User $destinatario, string $asunto, string $cuerpo, bool $borrador = false): Emails
    {
        $mensaje = Emails::firstOrCreate(['school_id' => $escuela->id, 'sender_id' => $remitente->id,
            'subject' => $asunto], ['body' => $cuerpo, 'is_draft' => $borrador]);
        if ($mensaje->wasRecentlyCreated) {
            $mensaje->recipients()->create(['recipient_id' => $destinatario->id, 'is_read' => false]);
        }
        return $mensaje;
    }

    private function imagen(Emails $mensaje, AdjuntosInstitucionalesService $archivos, string $letra): void
    {
        if (!$mensaje->wasRecentlyCreated) { return; }
        $temporal = tempnam(sys_get_temp_dir(), 'ave-qa-');
        if ($temporal === false) { throw new RuntimeException('No se pudo preparar la imagen QA.'); }
        try {
            $imagen = imagecreatetruecolor(640, 360);
            imagefill($imagen, 0, 0, imagecolorallocate($imagen, 32, 66, 108));
            imagestring($imagen, 5, 24, 24, 'AVE - Imagen ficticia QA '.$letra, imagecolorallocate($imagen, 255, 255, 255));
            if (!imagepng($imagen, $temporal)) { throw new RuntimeException('No se pudo generar la imagen QA.'); }
            imagedestroy($imagen);
            $archivo = new UploadedFile($temporal, 'qa-mensajeria-'.$letra.'.png', 'image/png', null, true);
            $mensaje->attachments()->create(['file_path' => $archivos->guardar($archivo, 'mensajes'),
                'file_name' => $archivo->getClientOriginalName(), 'mime_type' => $archivo->getMimeType()]);
            $mensaje->update(['has_attachments' => true]);
        } finally {
            unlink($temporal);
        }
    }

    private function cuenta(string $nombre): User
    {
        $usuario = User::where('email', $nombre.'@example.test')->sole();
        if ($usuario->numero_documento !== strtoupper('QA-'.$nombre) || $usuario->last_name !== 'Prueba'
            || !Hash::check('AVE012-Ficticia!26', $usuario->password)) {
            throw new RuntimeException('La cuenta no coincide con el fixture ficticio AVE-012.');
        }
        return $usuario;
    }
}

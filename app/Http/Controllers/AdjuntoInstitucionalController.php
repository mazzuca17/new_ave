<?php

namespace App\Http\Controllers;

use App\Models\EmailsAttachments;
use App\Models\ForumMessageAttachment;
use App\Services\AccesoInstitucionalService;
use Illuminate\Support\Facades\Storage;

class AdjuntoInstitucionalController extends Controller
{
    public function descargar(string $tipo, int $id)
    {
        $institucion = $this->institucionActiva()->id;
        if ($tipo === 'mensaje') {
            $rol = app(\App\Services\InstitutionContextService::class)->rolActivo(auth()->user());
            abort_unless(app(AccesoInstitucionalService::class)->puedeUsarMensajeria(auth()->user(), $rol, $institucion), 403);
            $adjunto = EmailsAttachments::findOrFail($id);
            $mensaje = \App\Models\Emails::where('school_id', $institucion)->findOrFail($adjunto->email_id);
            abort_unless($mensaje->sender_id === auth()->id() || (!$mensaje->is_draft && $mensaje->recipients()
                ->where('recipient_id', auth()->id())->whereNull('deleted_at')->exists()), 403);
            $prefijo = 'attachments/';
        } else {
            abort_unless($tipo === 'foro', 404);
            $adjunto = ForumMessageAttachment::with('message.forum')->findOrFail($id);
            $foro = $adjunto->message->forum;
            abort_unless($foro->school_id === $institucion && app(AccesoInstitucionalService::class)->materias()->contains((int) $foro->materia_id), 403);
            $prefijo = 'forum_attachments/';
        }
        $ruta = $adjunto->file_path;
        abort_if(strpos($ruta, '..') !== false || strpos($ruta, '\\') !== false, 404);
        $privado = strpos($ruta, 'private/ave012/') === 0;
        abort_unless($privado || strpos($ruta, $prefijo) === 0, 404);
        $disco = Storage::disk($privado ? 'local' : 'public');
        abort_unless($disco->exists($ruta), 404);
        $nombre = basename($adjunto->file_name ?: $ruta);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if (request()->boolean('imagen')) {
            $mime = mime_content_type($disco->path($ruta));
            if (in_array($mime, ['image/jpeg', 'image/png'], true)) {
                return $disco->response($ruta, $nombre, $headers + ['Content-Type' => $mime]);
            }
        }
        return $disco->download($ruta, $nombre, $headers);
    }
}

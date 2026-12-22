<?php

namespace App\Services;

use App\Models\Emails;
use App\Models\Forum;
use App\Models\User;
use App\Notifications\AnnouncementNotification;
use App\Notifications\ForumMessageNotification;

class NotificacionesInstitucionalesService
{
    public function comunicadoPublicado(\App\Models\Comunicado $comunicado, $destinatarios): void
    {
        \Illuminate\Support\Facades\Notification::send($destinatarios, new \App\Notifications\ComunicadoPublicadoNotification($comunicado));
    }

    public function marcarComunicadoLeido(User $usuario, int $id): void
    {
        $usuario->unreadNotifications()->where('type', \App\Notifications\ComunicadoPublicadoNotification::class)
            ->where('data->comunicado_id', $id)->get()->each->markAsRead();
    }
    public function mensajeEnviado(Emails $mensaje, $destinatarios): void
    {
        \Illuminate\Support\Facades\Notification::send($destinatarios, new AnnouncementNotification($mensaje));
    }

    public function marcarMensajeLeido(User $usuario, int $mensaje): void
    {
        $usuario->unreadNotifications()->where('type', AnnouncementNotification::class)->get()
            ->filter(function ($notificacion) use ($mensaje) {
                return (int) ($notificacion->data['announcement_id'] ?? 0) === $mensaje;
            })->each->markAsRead();
    }

    public function visibles(User $usuario, bool $noLeidas = false)
    {
        $contexto = request()->attributes->get('institution_context')
            ?? app(InstitutionContextService::class)->obtenerContexto($usuario);
        $consulta = $noLeidas ? $usuario->unreadNotifications() : $usuario->notifications();
        return $consulta->latest()->get()->filter(function ($notificacion) use ($contexto, $usuario) {
            $datos = $notificacion->data;
            if ($notificacion->type === \App\Notifications\ComunicadoPublicadoNotification::class) {
                if (!$contexto || app(InstitutionContextService::class)->esSuperadmin($usuario)
                    || !app(AccesoInstitucionalService::class)->puedeUsarMensajeria($usuario, $contexto['role']->name, $contexto['school_id'])) { return false; }
                return app(ComunicadosInstitucionalesService::class)->visibles()->whereNotNull('publicado_at')->whereNull('archivado_at')
                    ->whereKey($datos['comunicado_id'] ?? 0)->exists();
            }
            if ($notificacion->type === AnnouncementNotification::class) {
                if (!$contexto || app(InstitutionContextService::class)->esSuperadmin($usuario)) { return false; }
                if (!app(AccesoInstitucionalService::class)->puedeUsarMensajeria($usuario, $contexto['role']->name, $contexto['school_id'])) { return false; }
                return Emails::where('school_id', $contexto['school_id'])->estadoBorrador(false)->whereKey($datos['announcement_id'] ?? 0)
                    ->where(function ($consulta) use ($usuario) {
                        $consulta->where('sender_id', $usuario->id)->orWhereHas('recipients', function ($destinatario) use ($usuario) {
                            $destinatario->where('recipient_id', $usuario->id)->whereNull('deleted_at');
                        });
                    })->exists();
            }
            if ($notificacion->type === ForumMessageNotification::class) {
                if (!$contexto || app(InstitutionContextService::class)->esSuperadmin($usuario)) { return false; }
                return Forum::where('school_id', $contexto['school_id'])->whereKey($datos['forum_id'] ?? 0)
                    ->whereIn('materia_id', app(AccesoInstitucionalService::class)->materias())->exists();
            }
            return in_array($notificacion->type, [
                \App\Notifications\InvitacionInstitucionalNotification::class,
                \App\Notifications\ResponsabilidadAlumnoNotification::class,
                \App\Notifications\DesignacionAdministrativaNotification::class,
            ], true);
        })->values();
    }
}

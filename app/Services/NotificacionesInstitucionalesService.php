<?php

namespace App\Services;

use App\Models\Emails;
use App\Models\Forum;
use App\Models\User;
use App\Notifications\AnnouncementNotification;
use App\Notifications\ChatMensajeNotification;
use App\Notifications\ComunicadoPublicadoNotification;
use App\Notifications\ForumMessageNotification;
use Illuminate\Notifications\DatabaseNotification;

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

    public function chatEnviado(\App\Models\ChatConversacion $conversacion, \App\Models\ChatMensaje $mensaje, User $destinatario): void
    {
        $destinatario->notify(new \App\Notifications\ChatMensajeNotification($conversacion, $mensaje));
    }

    public function marcarChatLeido(User $usuario, int $conversacion, int $hasta): void
    {
        $usuario->unreadNotifications()->where('type', \App\Notifications\ChatMensajeNotification::class)
            ->where('data->conversacion_id', $conversacion)
            ->where('data->mensaje_id', '<=', $hasta)->update(['read_at' => now()]);
    }

    public function visibles(User $usuario, bool $noLeidas = false)
    {
        return $this->agruparVisibles($usuario, $noLeidas)->map(function ($grupo) {
            return $grupo->firstWhere('read_at', null) ?? $grupo->first();
        })->values();
    }

    public function marcarLeida(User $usuario, string $id): void
    {
        $grupo = $this->agruparVisibles($usuario, false)->first(function ($grupo) use ($id) {
            return $grupo->contains('id', $id);
        });
        abort_unless($grupo, 404);
        $grupo->each->markAsRead();
    }

    private function clave(DatabaseNotification $notificacion): string
    {
        $campos = [
            AnnouncementNotification::class => 'announcement_id',
            ComunicadoPublicadoNotification::class => 'comunicado_id',
            ChatMensajeNotification::class => 'mensaje_id',
        ];
        $campo = $campos[$notificacion->type] ?? null;
        return $campo ? $notificacion->type.':'.(int) $notificacion->data[$campo] : $notificacion->id;
    }

    private function agruparVisibles(User $usuario, bool $noLeidas)
    {
        $contexto = request()->attributes->get('institution_context')
            ?? app(InstitutionContextService::class)->obtenerContexto($usuario);
        $consulta = $noLeidas ? $usuario->unreadNotifications() : $usuario->notifications();
        $chatsVisibles = [];
        return $consulta->latest()->get()->filter(function ($notificacion) use ($contexto, $usuario, &$chatsVisibles) {
            $datos = $notificacion->data;
            if ($notificacion->type === \App\Notifications\CalificacionesNotification::class) {
                if (isset($datos['publicacion'])) {
                    return $contexto && (int) $datos['school_id'] === $contexto['school_id']
                        && $contexto['role']->name === $datos['rol']
                        && app(ConsultasCalificacionesService::class)->avisoVigente($usuario, $datos);
                }
                return $contexto && (int) $datos['school_id'] === $contexto['school_id']
                    && $contexto['role']->name === $datos['rol']
                    && app(AccesoInstitucionalService::class)->materias($usuario)->contains($datos['materia_id']);
            }
            if (isset($datos['school_id']) && in_array($notificacion->type, [
                AnnouncementNotification::class, ComunicadoPublicadoNotification::class, ChatMensajeNotification::class,
            ], true) && (!$contexto || (int) $datos['school_id'] !== $contexto['school_id'])) { return false; }
            if ($notificacion->type === \App\Notifications\ComunicadoPublicadoNotification::class) {
                if (!$contexto || app(InstitutionContextService::class)->esSuperadmin($usuario)
                    || !app(AccesoInstitucionalService::class)->puedeUsarMensajeria($usuario, $contexto['role']->name, $contexto['school_id'])) { return false; }
                return app(ComunicadosInstitucionalesService::class)->visibles()->whereNotNull('publicado_at')->whereNull('archivado_at')
                    ->whereKey($datos['comunicado_id'] ?? 0)->exists();
            }
            if ($notificacion->type === \App\Notifications\ChatMensajeNotification::class) {
                if (!$contexto || !isset($datos['school_id']) || (int) ($datos['mensaje_id'] ?? 0) <= 0) { return false; }
                $id = (int) ($datos['conversacion_id'] ?? 0);
                if (!isset($chatsVisibles[$id])) {
                    if (app(InstitutionContextService::class)->esSuperadmin($usuario)) { return false; }
                    $chat = app(ChatInstitucionalService::class);
                    $conversacion = $chat->conversaciones($contexto)->find($id);
                    $chatsVisibles[$id] = $conversacion && $chat->visible($conversacion, $usuario, $contexto);
                }
                return $chatsVisibles[$id];
            }
            if ($notificacion->type === AnnouncementNotification::class) {
                if (!$contexto || app(InstitutionContextService::class)->esSuperadmin($usuario)) { return false; }
                if (!app(AccesoInstitucionalService::class)->puedeUsarMensajeria($usuario, $contexto['role']->name, $contexto['school_id'])) { return false; }
                return Emails::where('school_id', $contexto['school_id'])->estadoBorrador(false)->whereKey($datos['announcement_id'] ?? 0)
                    ->whereHas('recipients', function ($destinatario) use ($usuario) {
                        $destinatario->where('recipient_id', $usuario->id)->whereNull('deleted_at');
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
        })->groupBy(function ($notificacion) {
            return $this->clave($notificacion);
        });
    }
}

<?php

namespace App\Notifications;

use App\Models\Comunicado;
use Illuminate\Notifications\Notification;

class ComunicadoPublicadoNotification extends Notification
{
    private $comunicado;

    public function __construct(Comunicado $comunicado)
    {
        $this->comunicado = $comunicado;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toDatabase($notifiable)
    {
        return ['school_id' => $this->comunicado->school_id, 'comunicado_id' => $this->comunicado->id,
            'title' => $this->comunicado->titulo, 'url' => route('comunicados.show', $this->comunicado->id), 'icon' => 'fa-bullhorn'];
    }
}

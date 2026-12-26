<?php

namespace App\Notifications;

use App\Models\ChatConversacion;
use App\Models\ChatMensaje;
use Illuminate\Notifications\Notification;

class ChatMensajeNotification extends Notification
{
    private $conversacion;
    private $mensaje;

    public function __construct(ChatConversacion $conversacion, ChatMensaje $mensaje)
    {
        $this->conversacion = $conversacion;
        $this->mensaje = $mensaje;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toDatabase($notifiable)
    {
        return [
            'school_id' => $this->conversacion->school_id,
            'conversacion_id' => $this->conversacion->id,
            'mensaje_id' => $this->mensaje->id,
            'title' => 'Nuevo mensaje de chat',
            'url' => route('chat.index', ['conversacion' => $this->conversacion->id]),
            'icon' => 'fa-comment',
        ];
    }
}

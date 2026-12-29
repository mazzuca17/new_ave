<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class CalificacionesNotification extends Notification
{
    private $datos;

    public function __construct(array $datos)
    {
        $this->datos = $datos;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toDatabase($notifiable)
    {
        return $this->datos;
    }
}
<?php

namespace App\Notifications;

use App\Models\ResponsabilidadAlumno;
use Illuminate\Notifications\Notification;

class ResponsabilidadAlumnoNotification extends Notification
{
    private $responsabilidad;

    public function __construct(ResponsabilidadAlumno $responsabilidad)
    {
        $this->responsabilidad = $responsabilidad;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toDatabase($notifiable)
    {
        return [
            'title' => 'Solicitud de responsabilidad institucional',
            'subject' => 'Tenés una solicitud para revisar desde tu cuenta.',
            'url' => route('responsabilidades.index'), 'icon' => 'fa-user-plus',
        ];
    }
}

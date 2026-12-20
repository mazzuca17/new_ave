<?php

namespace App\Notifications;

use App\Models\InvitacionInstitucional;
use Illuminate\Notifications\Notification;

class InvitacionInstitucionalNotification extends Notification
{
    protected $invitacion;

    public function __construct(InvitacionInstitucional $invitacion)
    {
        $this->invitacion = $invitacion;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toDatabase($notifiable)
    {
        return [
            'title' => 'Solicitud de vinculación institucional',
            'subject' => $this->invitacion->school->name.' solicita el perfil '.$this->invitacion->rol_solicitado,
            'url' => route('invitaciones.show', $this->invitacion->id),
            'invitacion_id' => $this->invitacion->id,
            'icon' => 'fa-user-plus',
        ];
    }
}

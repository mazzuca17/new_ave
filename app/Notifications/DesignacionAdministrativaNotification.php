<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class DesignacionAdministrativaNotification extends Notification
{
    public function via($notifiable) { return ['database']; }

    public function toDatabase($notifiable)
    {
        return ['title'=>'Designación administrativa','subject'=>'Tenés una designación para revisar desde tu cuenta.',
            'url'=>route('designaciones.index'),'icon'=>'fa-user-plus'];
    }
}

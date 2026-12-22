<?php

namespace App\Http\ViewComposers;

use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;

class NotificationsComposer
{
    public function compose(View $view)
    {
        if ($view->name() !== 'layouts.navbar') { return; }
        $user = Auth::user();
        $notifications = $user ? app(\App\Services\NotificacionesInstitucionalesService::class)->visibles($user, true) : collect();

        // Compartir las notificaciones con la vista
        $view->with('notifications', $notifications);
    }
}

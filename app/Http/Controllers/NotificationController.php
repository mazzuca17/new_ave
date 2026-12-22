<?php

namespace App\Http\Controllers;

class NotificationController extends Controller
{
    public function index()
    {
        $this->institucionActiva();
        $visibles = app(\App\Services\NotificacionesInstitucionalesService::class)->visibles(auth()->user());
        $pagina = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();
        $notifications = new \Illuminate\Pagination\LengthAwarePaginator($visibles->forPage($pagina, 20), $visibles->count(), 20, $pagina,
            ['path' => request()->url(), 'query' => request()->query()]);

        return view('notifications.index', compact('notifications'));
    }
}

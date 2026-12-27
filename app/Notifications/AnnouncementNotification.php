<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Messages\DatabaseMessage;
use App\Models\Emails;

class AnnouncementNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $announcement;

    public function __construct(Emails $announcement)
    {
        $this->announcement = $announcement;
        $this->afterCommit();
    }

    // 📌 Métodos de entrega: base de datos y correo
    public function via($notifiable)
    {
        return ['database'];
    }

    // 📌 Notificación por correo
    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->subject('📢 Nuevo anuncio: ' . $this->announcement->subject)
            ->greeting('Hola ' . $notifiable->name . ' 👋')
            ->line($this->announcement->body)
            ->action('Ver anuncio', url('/mensajes/' . $this->announcement->id))
            ->line('Gracias por tu atención.');
    }

    // 📌 Notificación en la base de datos
    public function toDatabase($notifiable)
    {
        return [
            'school_id'       => $this->announcement->school_id,
            'announcement_id' => $this->announcement->id,
            'url'             => route('mensajes.show', $this->announcement->id),
            'subject'         => $this->announcement->subject,
            'content'         => $this->announcement->body,
            'sender'          => $this->announcement->sender_id
        ];
    }
}

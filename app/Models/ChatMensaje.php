<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatMensaje extends Model
{
    protected $table = 'chat_mensajes';
    protected $fillable = ['conversacion_id', 'remitente', 'contenido', 'envio_id', 'leido_at'];
    protected $casts = ['leido_at' => 'datetime'];

    public function adjuntos()
    {
        return $this->hasMany(ChatAdjunto::class, 'mensaje_id');
    }
}

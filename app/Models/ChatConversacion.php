<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatConversacion extends Model
{
    protected $table = 'chat_conversaciones';
    protected $fillable = ['school_id', 'participante_a', 'participante_b'];

    public function mensajes()
    {
        return $this->hasMany(ChatMensaje::class, 'conversacion_id');
    }

    public function ultimoMensaje()
    {
        return $this->hasOne(ChatMensaje::class, 'conversacion_id')->latestOfMany();
    }

    public function participanteA()
    {
        return $this->belongsTo(SchoolUserRolePeriod::class, 'participante_a');
    }

    public function participanteB()
    {
        return $this->belongsTo(SchoolUserRolePeriod::class, 'participante_b');
    }
}

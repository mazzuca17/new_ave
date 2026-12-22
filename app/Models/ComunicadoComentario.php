<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComunicadoComentario extends Model
{
    protected $table = 'comunicados_comentarios';
    protected $fillable = ['user_id', 'contenido'];

    public function autor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

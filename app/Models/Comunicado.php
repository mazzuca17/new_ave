<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Comunicado extends Model
{
    protected $table = 'comunicados';
    protected $fillable = ['school_id', 'user_id', 'titulo', 'contenido', 'destinatarios', 'destacado', 'comentarios_habilitados', 'publicado_at', 'archivado_at'];
    protected $casts = ['destinatarios' => 'array', 'destacado' => 'boolean', 'comentarios_habilitados' => 'boolean', 'publicado_at' => 'datetime', 'archivado_at' => 'datetime'];

    public function autor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function adjuntos()
    {
        return $this->hasMany(ComunicadoAdjunto::class);
    }

    public function comentarios()
    {
        return $this->hasMany(ComunicadoComentario::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComunicadoAdjunto extends Model
{
    protected $table = 'comunicados_adjuntos';
    protected $fillable = ['file_path', 'file_name', 'mime_type'];
}

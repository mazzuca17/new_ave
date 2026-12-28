<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Evaluacion extends Model
{
    protected $table = 'evaluaciones';
    protected $casts = ['escala' => 'array'];

    public function calificaciones()
    {
        return $this->hasMany(Grades::class, 'evaluacion_id');
    }
}

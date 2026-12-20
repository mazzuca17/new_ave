<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Parentesco extends Model
{
    protected $table = 'padres_hijos';
    protected $fillable = ['padre_id', 'hijo_id', 'relation'];
}

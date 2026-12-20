<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PeriodoPerfil extends Model
{
    protected $table = 'periodos_perfiles';
    public $timestamps = false;
    protected $guarded = ['id', 'abierto'];
    protected $casts = ['inicio' => 'datetime', 'fin' => 'datetime'];

    protected static function booted()
    {
        static::creating(function ($periodo) {
            if (!in_array($periodo->estado, ['activa', 'suspendida', 'finalizada'], true)
                || !$periodo->inicio || ($periodo->fin && $periodo->fin->lt($periodo->inicio))
                || ($periodo->estado === 'finalizada' && !$periodo->fin)
                || ((bool) $periodo->student_id === (bool) $periodo->profesor_id)) {
                throw new \InvalidArgumentException('El período del perfil no es válido.');
            }
            $campo = $periodo->student_id ? 'student_id' : 'profesor_id';
            $tabla = $periodo->student_id ? 'students' : 'profesors';
            DB::table($tabla)->where('id', $periodo->$campo)->lockForUpdate()->first();
            foreach (static::where($campo, $periodo->$campo)->lockForUpdate()->get() as $anterior) {
                if (SchoolUserPeriod::seSolapan($periodo->inicio, $periodo->fin, $anterior->inicio, $anterior->fin)) {
                    throw new \InvalidArgumentException('El período del perfil se solapa con uno existente.');
                }
            }
        });
    }
}

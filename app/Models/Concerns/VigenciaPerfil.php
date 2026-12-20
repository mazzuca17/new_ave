<?php

namespace App\Models\Concerns;

use App\Models\PeriodoPerfil;

trait VigenciaPerfil
{
    public static function bootVigenciaPerfil()
    {
        static::created(function ($perfil) {
            $perfil->periodos()->create([
                'estado' => 'activa', 'inicio' => now(), 'motivo' => 'Alta de perfil institucional',
                'created_by' => auth()->id(),
            ]);
        });
    }

    public function periodos()
    {
        return $this->hasMany(PeriodoPerfil::class, $this->getTable() === 'students' ? 'student_id' : 'profesor_id');
    }

    public function periodoAbierto()
    {
        return $this->hasOne(PeriodoPerfil::class, $this->getTable() === 'students' ? 'student_id' : 'profesor_id')
            ->whereNull('fin');
    }
}

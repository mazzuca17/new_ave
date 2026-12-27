<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AcademicPeriods extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'orden', 'start_date', 'end_date', 'type'];

    public function ciclo()
    {
        return $this->belongsTo(AcademicYears::class, 'academic_years_id');
    }

    public function calificaciones()
    {
        return $this->hasMany(Grades::class, 'academic_period_id');
    }
}

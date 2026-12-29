<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GradingSchemes extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'use_letter_range', 'min_grade', 'max_grade', 'passing_grade',
        'decimales', 'redondeo', 'modalidad', 'ponderaciones', 'activo',
    ];

    protected $casts = ['activo' => 'boolean', 'use_letter_range' => 'boolean', 'ponderaciones' => 'array'];

    public function detalles()
    {
        return $this->hasMany(GradingSchemaDetails::class, 'id_grading_schemes');
    }
}

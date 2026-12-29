<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GradingSchemaDetails extends Model
{
    use HasFactory;

    protected $table = 'grading_schema_details';
    protected $fillable = ['valor', 'label', 'aprueba', 'status'];
}

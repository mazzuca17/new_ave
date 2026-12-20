<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResponsabilidadAlumno extends Model
{
    protected $table = 'responsabilidades_alumnos';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $hidden = ['email_hash', 'token_hash', 'clave_pendiente', 'referencia_interna'];
    protected $casts = [
        'aprobada_at' => 'datetime', 'aceptada_at' => 'datetime', 'consentimiento_at' => 'datetime',
        'consentimiento_retirado_at' => 'datetime', 'expires_at' => 'datetime', 'token_expires_at' => 'datetime',
    ];

    public function alumno()
    {
        return $this->belongsTo(Students::class, 'student_id');
    }

    public function institucion()
    {
        return $this->belongsTo(Schools::class, 'school_id');
    }

    public function destinatario()
    {
        return $this->belongsTo(User::class, 'destinatario_id');
    }
}

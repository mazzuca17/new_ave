<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvitacionInstitucional extends Model
{
    protected $table = 'invitaciones_institucionales';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = [
        'id', 'school_id', 'destinatario_id', 'solicitada_por', 'rol_solicitante_id', 'rol_solicitado',
        'academic_year_course_id', 'email_hash', 'estado', 'clave_pendiente', 'token_hash', 'token_expires_at',
        'expires_at', 'aceptada_at', 'aceptada_por', 'revocada_at', 'revocada_por', 'school_user_id',
        'token_version_institucional',
    ];
    protected $hidden = ['email_hash', 'token_hash', 'clave_pendiente', 'destinatario_id'];
    protected $casts = [
        'expires_at' => 'datetime', 'token_expires_at' => 'datetime', 'aceptada_at' => 'datetime', 'revocada_at' => 'datetime',
    ];

    public function school()
    {
        return $this->belongsTo(Schools::class, 'school_id');
    }

    public function cursoCiclo()
    {
        return $this->belongsTo(AcademicYearCourses::class, 'academic_year_course_id');
    }

    public function getEstadoEfectivoAttribute()
    {
        return $this->estado === 'pendiente' && $this->expires_at->lte(now()) ? 'vencida' : $this->estado;
    }
}

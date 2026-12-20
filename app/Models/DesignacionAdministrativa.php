<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DesignacionAdministrativa extends Model
{
    protected $table = 'designaciones_administrativas';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $hidden = ['token_hash','email_hash','clave_pendiente'];
    protected $casts = ['expires_at' => 'datetime', 'aceptada_at' => 'datetime', 'token_expires_at' => 'datetime'];

    public function institucion()
    {
        return $this->belongsTo(Schools::class, 'school_id');
    }
}

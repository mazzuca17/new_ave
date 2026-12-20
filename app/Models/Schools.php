<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Schools extends Model
{
    use HasFactory;

    protected $table    = 'schools';
    protected $fillable = ['name', 'description', 'image_profile', 'user_id', 'estado'];
    protected $casts = ['is_active' => 'boolean', 'version_institucional' => 'integer'];
    protected $attributes = ['estado' => 'suspendida', 'is_active' => false, 'version_institucional' => 1];

    public function setEstadoAttribute(string $estado): void
    {
        $this->attributes['estado'] = $estado;
        $this->attributes['is_active'] = $estado === 'activa';
    }

    public function estaOperativa(): bool
    {
        return $this->estado === 'activa' && $this->is_active;
    }


    /**
     * user
     *
     * @author Matías
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function users()
    {
        return $this->hasMany(User::class, 'school_id');
    }

    public function memberships()
    {
        return $this->hasMany(SchoolUser::class, 'school_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;
    use HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'last_name',
        'email',
        'image_profile',
        'school_id',
        'password',
        'numero_documento',
        'tipo_documento',
        'pais_documento',
        'fecha_nacimiento',
        'genero',
        'direccion',
        'telefono',
        'nacionalidad',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'numero_documento',
        'tipo_documento',
        'pais_documento',
        'fecha_nacimiento',
        'genero',
        'direccion',
        'telefono',
        'nacionalidad',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function getRolesAttribute()
    {
        $roles = $this->getRelationValue('roles');

        if (!$this->exists || !auth()->check() || (int) auth()->id() !== (int) $this->id) {
            return $roles;
        }

        $contexto = request()->attributes->get('institution_context');
        if ($contexto) {
            return $roles->where('id', $contexto['role_id'])
                ->where('team_id', $contexto['school_id'])->values();
        }

        return $roles->where('team_id', \App\Services\InstitutionContextService::TEAM_GLOBAL)
            ->where('name', 'Superadmin')->values();
    }

    public function getProfileImageUrlAttribute()
    {
        if (is_null($this->image)) {
            return asset('avatar.png');
        }
    }
  

    /**
     * school
     *
     * @author Matías
     */
    public function school()
    {
        return $this->belongsTo(Schools::class, 'school_id');
    }

    public function memberships()
    {
        return $this->hasMany(SchoolUser::class, 'user_id');
    }

    public function schools()
    {
        return $this->belongsToMany(Schools::class, 'school_user', 'user_id', 'school_id')
            ->withPivot(['status', 'created_by', 'updated_by'])
            ->withTimestamps();
    }

    public function docente()
    {
        return $this->hasOne(Profesors::class, 'user_id')
            ->where('school_id', request()->attributes->get('institution_context')['school_id'] ?? null);
    }

    public function student()
    {
        return $this->hasOne(Students::class, 'user_id')
            ->where('school_id', request()->attributes->get('institution_context')['school_id'] ?? null);
    }

    public function students()
    {
        return $this->hasMany(Students::class, 'user_id');
    }

    public function profesors()
    {
        return $this->hasMany(Profesors::class, 'user_id');
    }
}

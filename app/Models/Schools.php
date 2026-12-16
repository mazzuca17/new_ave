<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Schools extends Model
{
    use HasFactory;

    protected $table    = 'schools';
    protected $fillable = ['name', 'description', 'image_profile', 'user_id'];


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

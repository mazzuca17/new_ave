<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Services\IdentidadPersonalService;
use Illuminate\Validation\ValidationException;

trait DatosPersonales
{
    protected static function bootDatosPersonales()
    {
        static::saving(function ($perfil) {
            $usuario = User::findOrFail($perfil->user_id);
            foreach (array_merge(['dni'], IdentidadPersonalService::CAMPOS) as $campo) {
                $valor = $perfil->getAttributes()[$campo] ?? null;
                $global = $usuario->getAttribute($campo === 'dni' ? 'numero_documento' : $campo);
                if (($perfil->exists && $perfil->isDirty($campo))
                    || (!$perfil->exists && $valor !== null && (string) $valor !== (string) $global)) {
                    throw ValidationException::withMessages([$campo => 'Los datos personales se conservan en la identidad global, no en el perfil institucional.']);
                }
                if (!$perfil->exists) { $perfil->setAttribute($campo, null); }
            }
        });
    }

    public function getDniAttribute($valor) { return optional($this->user)->numero_documento; }
    public function getFechaNacimientoAttribute($valor) { return optional($this->user)->fecha_nacimiento; }
    public function getGeneroAttribute($valor) { return optional($this->user)->genero; }
    public function getDireccionAttribute($valor) { return optional($this->user)->direccion; }
    public function getTelefonoAttribute($valor) { return optional($this->user)->telefono; }
    public function getNacionalidadAttribute($valor) { return optional($this->user)->nacionalidad; }
    public function getImageProfileAttribute($valor) { return optional($this->user)->image_profile; }
}

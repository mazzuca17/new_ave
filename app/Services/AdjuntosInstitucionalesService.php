<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdjuntosInstitucionalesService
{
    private $rutas = [];

    public function guardar($archivo, string $directorio): string
    {
        $ruta = $archivo->store('private/ave012/'.$directorio, 'local');
        if (!$ruta) { throw new \RuntimeException('No se pudo guardar el adjunto.'); }
        $this->rutas[] = $ruta;
        return $ruta;
    }

    public function transaccion(callable $operacion)
    {
        try {
            return DB::transaction(function () use ($operacion) { return $operacion($this); });
        } catch (\Throwable $error) {
            foreach ($this->rutas as $ruta) { Storage::disk('local')->delete($ruta); }
            throw $error;
        } finally {
            $this->rutas = [];
        }
    }
}

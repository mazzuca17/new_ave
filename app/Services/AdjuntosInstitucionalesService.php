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

    public function copiarMensaje(string $ruta): string
    {
        abort_if(strpos($ruta, '..') !== false || strpos($ruta, '\\') !== false, 404);
        $privado = strpos($ruta, 'private/ave012/mensajes/') === 0;
        abort_unless($privado || strpos($ruta, 'attachments/') === 0, 404);
        $origen = Storage::disk($privado ? 'local' : 'public');
        abort_unless($origen->exists($ruta), 404);
        $destino = 'private/ave012/mensajes/'.\Illuminate\Support\Str::uuid().'.'.pathinfo($ruta, PATHINFO_EXTENSION);
        $this->rutas[] = $destino;
        $flujo = $origen->readStream($ruta);
        try {
            if (!Storage::disk('local')->put($destino, $flujo)) {
                throw new \RuntimeException('No se pudo copiar el adjunto.');
            }
        } finally {
            if (is_resource($flujo)) { fclose($flujo); }
        }
        return $destino;
    }

    public function eliminarMensajesAlConfirmar($rutas): void
    {
        $this->eliminarAlConfirmar($rutas, 'mensajes');
    }

    public function eliminarAlConfirmar($rutas, string $directorio): void
    {
        DB::afterCommit(function () use ($rutas, $directorio) {
            foreach ($rutas as $ruta) {
                if (strpos($ruta, 'private/ave012/'.$directorio.'/') === 0 && strpos($ruta, '..') === false && strpos($ruta, '\\') === false) {
                    Storage::disk('local')->delete($ruta);
                }
            }
        });
    }
}

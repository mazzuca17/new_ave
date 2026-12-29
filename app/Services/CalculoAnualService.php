<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class CalculoAnualService
{
    private $resultados;

    public function __construct(ResultadosAcademicosService $resultados)
    {
        $this->resultados = $resultados;
    }

    public function validar($valor, array $escala): string
    {
        if ($escala['conceptos']) {
            if (in_array($valor, array_column($escala['conceptos'], 'valor'), true)) {
                return $valor;
            }
        } else {
            $valor = str_replace(',', '.', $valor);
            if (preg_match('/^-?\d+(\.\d{1,2})?$/D', $valor) && $valor >= $escala['minimo'] && $valor <= $escala['maximo']) {
                return $valor;
            }
        }
        throw ValidationException::withMessages(['valor' => 'Ingresá una calificación válida para la escala.']);
    }

    public function recuperar($original, $valor, array $escala, string $criterio)
    {
        if ($original === null && $criterio === 'minima') {
            return min($valor, $escala['aprobacion']);
        }
        if ($original === null || $criterio === 'ultima') {
            return $valor;
        }
        if ($escala['conceptos']) {
            $conceptos = collect($escala['conceptos'])->keyBy('valor');
            if ($criterio !== 'mayor' || !isset($conceptos[$original]['aprueba'], $conceptos[$valor]['aprueba'])) {
                throw ValidationException::withMessages(['criterio' => 'Para conceptos elegí última nota o mayor según aprobación.']);
            }
            return $conceptos[$valor]['aprueba'] > $conceptos[$original]['aprueba'] ? $valor : $original;
        }
        switch ($criterio) {
            case 'mayor':
                return max($original, $valor);
            case 'promedio':
                return $this->resultados->redondear(($original + $valor) / 2, $escala);
            case 'minima':
                return max($original, min($valor, $escala['aprobacion']));
        }
        throw ValidationException::withMessages(['criterio' => 'Criterio de recuperación inválido.']);
    }

    public function aprueba($valor, array $escala): bool
    {
        if ($escala['conceptos']) {
            return (bool) (collect($escala['conceptos'])->firstWhere('valor', $valor)['aprueba'] ?? false);
        }
        return $valor >= $escala['aprobacion'];
    }

    public function recalcular(array $evaluaciones, array $escala)
    {
        $notas = [];
        $pruebas = [];
        foreach ($evaluaciones as $clave => $fila) {
            $pruebas[] = (object) ['id' => $clave, 'escala' => $escala, 'criterio' => $fila['criterio'], 'nombre' => $fila['nombre']];
            $notas['1-'.$clave] = (object) ['grade_value' => $fila['valor'], 'estado' => $fila['valor'] === null ? 'pendiente' : 'calificada'];
        }
        $resultado = $this->resultados->calcular(collect([1]), collect($pruebas), collect($notas))[1];
        return $resultado['completo'] ? $resultado['promedio'] : null;
    }

    public function anual(array $periodos, array $reglas, array $escala, $integradora, $concepto): array
    {
        $valor = null;
        $situacion = 'pendiente';
        $mensaje = null;
        $total = $pesos = 0;
        $todos = true;
        foreach ($periodos as $indice => $periodo) {
            if ($periodo['valor'] === null) {
                $mensaje = 'Falta resolver '.$periodo['nombre'];
                break;
            }
            $todos = $todos && $periodo['aprueba'];
            if (!$escala['conceptos']) {
                $peso = $reglas['metodo'] === 'simple' ? 1 : ($reglas['pesos'][$indice] ?? 0);
                $pesos += $peso;
                $total += $periodo['valor'] * $peso;
            }
        }
        if (!$mensaje && $reglas['integradora'] && $integradora === null) {
            $mensaje = 'Falta la integradora final';
        }
        if (!$mensaje && $escala['conceptos']) {
            $valor = $concepto;
            $mensaje = $valor === null ? 'Falta determinar el concepto anual' : null;
        } elseif (!$mensaje) {
            if (!$pesos || ($reglas['metodo'] === 'ponderado' && count($reglas['pesos']) !== count($periodos))) {
                $mensaje = 'Revisá los pesos de los períodos';
            } else {
                $media = $total / $pesos;
                if ($reglas['integradora']) {
                    $media += ($integradora - $media) * $reglas['porcentaje'] / 100;
                }
                $valor = $this->resultados->redondear($media, $reglas);
            }
        }
        if ($valor !== null) {
            $promedio = $this->aprueba($valor, $escala);
            $aprobado = ($reglas['exigencia'] === 'todos' || $promedio)
                && ($reglas['exigencia'] === 'promedio' || $todos);
            $situacion = $aprobado ? 'aprobado' : 'no_aprobado';
        }
        return compact('valor', 'situacion', 'mensaje');
    }
}

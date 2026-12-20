<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function relevarIdentidades(): array
    {
        $identidades = [];
        $documentos = [];
        $conflictos = [];
        $campos = ['fecha_nacimiento', 'genero', 'direccion', 'telefono', 'nacionalidad', 'image_profile'];
        foreach (DB::table('users')->orderBy('id')->get() as $usuario) {
            $datos = [];
            $perfiles = DB::table('students')->where('user_id', $usuario->id)->get()
                ->concat(DB::table('profesors')->where('user_id', $usuario->id)->get());
            foreach (array_merge(['numero_documento'], $campos) as $campo) {
                $valores = [];
                foreach (array_merge([$usuario], $perfiles->all()) as $registro) {
                    $valor = $campo === 'numero_documento'
                        ? ($registro->numero_documento ?? $registro->dni ?? null)
                        : ($registro->$campo ?? null);
                    if ($valor !== null && trim((string) $valor) !== '') {
                        $valor = trim((string) $valor);
                        if ($campo === 'numero_documento') { $valor = mb_strtoupper($valor); }
                        $valores[$valor] = $valor;
                    }
                }
                if (count($valores) > 1) { $conflictos[$campo] = ($conflictos[$campo] ?? 0) + 1; }
                $datos[$campo] = $valores ? reset($valores) : null;
            }
            $numero = $datos['numero_documento'];
            if ($numero !== null) {
                $tipo = $usuario->tipo_documento ?? null;
                $pais = $usuario->pais_documento ?? null;
                foreach ($documentos[$numero] ?? [] as $anterior) {
                    if (!$tipo || !$pais || !$anterior['tipo'] || !$anterior['pais'] || ($tipo === $anterior['tipo'] && $pais === $anterior['pais'])) {
                        $conflictos['documentos_entre_cuentas'] = ($conflictos['documentos_entre_cuentas'] ?? 0) + 1;
                    }
                }
                $documentos[$numero][] = ['tipo' => $tipo, 'pais' => $pais];
            }
            $identidades[$usuario->id] = $datos;
        }
        if ($conflictos) {
            throw new RuntimeException('Existen conflictos de identidad que requieren revision, sin fusionar cuentas: '.json_encode($conflictos));
        }
        return $identidades;
    }

    public function up()
    {
        $identidades = $this->relevarIdentidades();
        if (!Schema::hasColumn('users', 'numero_documento')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('numero_documento', 255)->nullable()->index();
                $table->string('tipo_documento', 30)->nullable();
                $table->char('pais_documento', 2)->nullable();
                $table->date('fecha_nacimiento')->nullable();
                $table->enum('genero', ['masculino', 'femenino', 'otro'])->nullable();
                $table->string('direccion')->nullable();
                $table->string('telefono')->nullable();
                $table->string('nacionalidad')->nullable();
                $table->unique(['tipo_documento', 'pais_documento', 'numero_documento'], 'users_documento_unique');
            });
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_documento_completo_check CHECK (
                (numero_documento IS NULL AND tipo_documento IS NULL AND pais_documento IS NULL)
                OR (numero_documento IS NOT NULL AND (
                    (tipo_documento IS NULL AND pais_documento IS NULL)
                    OR (tipo_documento IS NOT NULL AND pais_documento IS NOT NULL)
                ))
            )');
        }
        DB::transaction(function () use ($identidades) {
            foreach ($identidades as $id => $datos) { DB::table('users')->where('id', $id)->update($datos); }
        });
        foreach (['students', 'profesors'] as $tabla) {
            $indice = DB::table('information_schema.STATISTICS')
                ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
                ->where('TABLE_NAME', $tabla)->where('INDEX_NAME', $tabla.'_dni_unique')->exists();
            if ($indice) {
                DB::statement('ALTER TABLE `'.$tabla.'` MODIFY dni VARCHAR(255) NULL,
                    DROP INDEX `'.$tabla.'_dni_unique`, ADD INDEX `'.$tabla.'_dni_index` (dni)');
            }
        }
    }

    public function down()
    {
        throw new RuntimeException('La identidad personal requiere una reversion especifica para preservar los datos.');
    }
};

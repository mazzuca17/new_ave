<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        $inconsistencias = [];
        foreach (['students', 'profesors'] as $tabla) {
            $invalidos = DB::table($tabla.' as perfil')
                ->leftJoin('school_user as membresia', function ($join) {
                    $join->on('membresia.id', '=', 'perfil.school_user_id')
                        ->on('membresia.user_id', '=', 'perfil.user_id')
                        ->on('membresia.school_id', '=', 'perfil.school_id');
                })->whereNull('membresia.id')->count();
            $duplicados = DB::table($tabla)->select('school_user_id')
                ->groupBy('school_user_id')->havingRaw('COUNT(*) > 1')->get()->count();

            if ($invalidos || $duplicados) {
                $inconsistencias[] = $tabla.': '.$invalidos.' referencias inconsistentes y '.$duplicados.' membresias duplicadas.';
            }
        }

        if ($inconsistencias) {
            throw new RuntimeException('No se pueden consolidar los perfiles institucionales. '.implode(' ', $inconsistencias));
        }

        if (!$this->indiceExiste('school_user', 'school_user_id_user_school_unique')) {
            DB::statement('ALTER TABLE school_user ADD UNIQUE KEY school_user_id_user_school_unique (id, user_id, school_id)');
        }

        foreach (['students', 'profesors'] as $tabla) {
            if (!$this->indiceExiste($tabla, $tabla.'_school_user_unique')) {
                DB::statement('ALTER TABLE `'.$tabla.'`
                    MODIFY school_user_id BIGINT UNSIGNED NOT NULL,
                    ADD UNIQUE KEY `'.$tabla.'_school_user_unique` (school_user_id),
                    ADD CONSTRAINT `'.$tabla.'_membership_consistency_foreign`
                        FOREIGN KEY (school_user_id, user_id, school_id)
                        REFERENCES school_user (id, user_id, school_id)
                        ON DELETE RESTRICT ON UPDATE RESTRICT');
            }
        }
    }

    public function down()
    {
        throw new RuntimeException('Las restricciones de perfiles institucionales requieren una reversion especifica para preservar el historial.');
    }

    private function indiceExiste(string $tabla, string $indice): bool
    {
        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', $tabla)->where('INDEX_NAME', $indice)->exists();
    }
};

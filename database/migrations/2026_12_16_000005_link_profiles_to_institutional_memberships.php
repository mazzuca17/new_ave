<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        $inconsistencias = [];
        foreach (['students', 'profesors'] as $tabla) {
            $duplicados = DB::table($tabla)->select('user_id', 'school_id')
                ->groupBy('user_id', 'school_id')->havingRaw('COUNT(*) > 1')->get()->count();
            $sinMembresia = DB::table($tabla.' as perfil')
                ->leftJoin('school_user as membresia', function ($join) {
                    $join->on('membresia.user_id', '=', 'perfil.user_id')
                        ->on('membresia.school_id', '=', 'perfil.school_id');
                })->whereNull('membresia.id')->count();

            if ($duplicados || $sinMembresia) {
                $inconsistencias[] = $tabla.': '.$duplicados.' pares duplicados y '.$sinMembresia.' perfiles sin membresia exacta.';
            }
        }

        if ($inconsistencias) {
            throw new RuntimeException('No se pueden vincular los perfiles institucionales. '.implode(' ', $inconsistencias));
        }

        foreach (['students', 'profesors'] as $tabla) {
            if (!Schema::hasColumn($tabla, 'school_user_id')) {
                Schema::table($tabla, function (Blueprint $table) {
                    $table->unsignedBigInteger('school_user_id')->nullable();
                });
            }

            DB::statement('UPDATE `'.$tabla.'` AS perfil
                INNER JOIN school_user AS membresia
                    ON membresia.user_id = perfil.user_id AND membresia.school_id = perfil.school_id
                SET perfil.school_user_id = membresia.id
                WHERE perfil.school_user_id IS NULL');
        }
    }

    public function down()
    {
        throw new RuntimeException('La vinculacion de perfiles institucionales requiere una reversion especifica para preservar el historial.');
    }
};

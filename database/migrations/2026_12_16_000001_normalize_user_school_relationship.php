<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        $usuariosSinInstitucion = DB::table('users')
            ->leftJoin('schools', 'schools.id', '=', 'users.school_id')
            ->whereNotNull('users.school_id')
            ->whereNull('schools.id')
            ->count();

        if ($usuariosSinInstitucion > 0) {
            throw new RuntimeException('No se puede agregar la FK de users.school_id: existen usuarios con una institución inexistente.');
        }

        DB::statement('ALTER TABLE users MODIFY school_id BIGINT UNSIGNED NULL');

        $superadmins = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'Superadmin')
            ->where('model_has_roles.model_type', 'App\\Models\\User')
            ->pluck('model_has_roles.model_id');

        if ($superadmins->isNotEmpty()) {
            DB::table('users')
                ->whereIn('id', $superadmins)
                ->update(['school_id' => null]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('school_id', 'users_school_id_foreign')
                ->references('id')
                ->on('schools')
                ->onUpdate('restrict')
                ->onDelete('restrict');
        });
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign('users_school_id_foreign');
        });

        DB::statement('ALTER TABLE users MODIFY school_id BIGINT UNSIGNED NOT NULL');
    }
};

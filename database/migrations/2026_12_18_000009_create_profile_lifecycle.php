<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('periodos_perfiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id')->nullable();
            $table->unsignedBigInteger('profesor_id')->nullable();
            $table->enum('estado', ['activa', 'suspendida', 'finalizada']);
            $table->dateTime('inicio');
            $table->dateTime('fin')->nullable();
            $table->string('motivo');
            $table->string('motivo_cierre')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->unsignedTinyInteger('abierto')->nullable()->storedAs('IF(fin IS NULL, 1, NULL)');
            $table->unique(['student_id', 'abierto']);
            $table->unique(['profesor_id', 'abierto']);
            $table->foreign('student_id')->references('id')->on('students')->onDelete('restrict');
            $table->foreign('profesor_id')->references('id')->on('profesors')->onDelete('restrict');
            foreach (['created_by', 'ended_by'] as $campo) {
                $table->foreign($campo)->references('id')->on('users')->onDelete('restrict');
            }
        });
        DB::statement("ALTER TABLE periodos_perfiles ADD CONSTRAINT periodos_perfil_check CHECK (
            (student_id IS NULL) <> (profesor_id IS NULL))");
        DB::statement("ALTER TABLE periodos_perfiles ADD CONSTRAINT periodos_fechas_check CHECK (
            (fin IS NULL OR fin >= inicio) AND (estado <> 'finalizada' OR fin IS NOT NULL))");
        Schema::create('operaciones_perfiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('periodo_id');
            $table->unsignedBigInteger('responsable_id');
            $table->string('operacion', 30);
            $table->string('motivo');
            $table->dateTime('fecha');
            $table->char('huella', 64);
            $table->json('registros_afectados');
            $table->foreign('periodo_id')->references('id')->on('periodos_perfiles')->onDelete('restrict');
            $table->foreign('responsable_id')->references('id')->on('users')->onDelete('restrict');
        });
        Schema::table('subject_teacher', function (Blueprint $table) {
            $table->dateTime('finalizada_at')->nullable();
            $table->unsignedBigInteger('finalizada_por')->nullable();
            $table->string('motivo_finalizacion')->nullable();
            $table->foreign('finalizada_por')->references('id')->on('users')->onDelete('restrict');
            $table->index(['teacher_id', 'finalizada_at']);
        });
        foreach (['students' => 'student_id', 'profesors' => 'profesor_id'] as $tabla => $campo) {
            foreach (DB::table($tabla)->orderBy('id')->get() as $perfil) {
                DB::table('periodos_perfiles')->insert([
                    $campo => $perfil->id, 'estado' => 'activa', 'inicio' => $perfil->created_at ?: now(),
                    'motivo' => 'Perfil existente al incorporar el ciclo de vida; no concede roles ni acceso',
                ]);
            }
        }
        $permiso = DB::table('permissions')->insertGetId([
            'name' => 'gestionar vigencia de perfiles', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (DB::table('roles')->where('name', 'Colegio')->where('guard_name', 'web')->pluck('id') as $rol) {
            DB::table('role_has_permissions')->insert(['role_id' => $rol, 'permission_id' => $permiso]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        throw new RuntimeException('La vigencia y auditoría de perfiles requieren una reversión específica.');
    }
};

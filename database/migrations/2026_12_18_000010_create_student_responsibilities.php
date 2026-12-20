<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (DB::table('padres_hijos')->exists()) {
            throw new RuntimeException('Los vínculos familiares legacy requieren revisar sus referencias antes de migrar.');
        }
        DB::statement('ALTER TABLE padres_hijos MODIFY relation VARCHAR(50) NOT NULL');
        Schema::table('padres_hijos', function (Blueprint $table) {
            $table->unique(['padre_id', 'hijo_id']);
            $table->foreign('padre_id')->references('id')->on('users')->onDelete('restrict');
            $table->foreign('hijo_id')->references('id')->on('users')->onDelete('restrict');
        });
        DB::statement('ALTER TABLE padres_hijos ADD CONSTRAINT familiares_personas_check CHECK (padre_id <> hijo_id)');
        Schema::create('responsabilidades_alumnos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('destinatario_id')->nullable();
            $table->unsignedBigInteger('school_user_id')->nullable();
            $table->unsignedBigInteger('parentesco_id')->nullable();
            $table->unsignedBigInteger('solicitada_por');
            $table->unsignedBigInteger('rol_solicitante_id');
            $table->char('email_hash', 64);
            $table->char('clave_pendiente', 64)->nullable()->unique();
            $table->string('parentesco_declarado', 50);
            $table->string('estado', 30)->default('pendiente');
            $table->unsignedBigInteger('aprobada_por')->nullable();
            $table->unsignedBigInteger('rol_aprobador_id')->nullable();
            $table->dateTime('aprobada_at')->nullable();
            $table->string('tipo_verificacion')->nullable();
            $table->string('referencia_interna')->nullable();
            $table->dateTime('aceptada_at')->nullable();
            $table->dateTime('consentimiento_at')->nullable();
            $table->dateTime('consentimiento_retirado_at')->nullable();
            $table->dateTime('expires_at');
            $table->char('token_hash', 64)->nullable();
            $table->dateTime('token_expires_at')->nullable();
            $table->unsignedBigInteger('token_usuario_id')->nullable();
            $table->string('token_proposito', 20)->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'destinatario_id']);
            foreach (['destinatario_id', 'solicitada_por', 'aprobada_por', 'token_usuario_id'] as $campo) {
                $table->foreign($campo)->references('id')->on('users')->onDelete('restrict');
            }
            $table->foreign('school_id')->references('id')->on('schools')->onDelete('restrict');
            $table->foreign('student_id')->references('id')->on('students')->onDelete('restrict');
            $table->foreign('school_user_id')->references('id')->on('school_user')->onDelete('restrict');
            $table->foreign('parentesco_id')->references('id')->on('padres_hijos')->onDelete('restrict');
            $table->foreign('rol_solicitante_id')->references('id')->on('roles')->onDelete('restrict');
            $table->foreign('rol_aprobador_id')->references('id')->on('roles')->onDelete('restrict');
            $table->index(['school_id', 'estado']);
        });
        Schema::create('periodos_responsabilidades', function (Blueprint $table) {
            $table->id();
            $table->uuid('responsabilidad_id');
            $table->dateTime('inicio');
            $table->dateTime('fin')->nullable();
            $table->string('motivo');
            $table->string('motivo_cierre')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->unsignedTinyInteger('abierto')->nullable()->storedAs('IF(fin IS NULL, 1, NULL)');
            $table->unique(['responsabilidad_id', 'abierto']);
            $table->foreign('responsabilidad_id')->references('id')->on('responsabilidades_alumnos')->onDelete('restrict');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('restrict');
            $table->foreign('ended_by')->references('id')->on('users')->onDelete('restrict');
        });
        DB::statement('ALTER TABLE periodos_responsabilidades ADD CONSTRAINT responsabilidades_fechas_check CHECK (fin IS NULL OR fin >= inicio)');
        Schema::create('operaciones_responsabilidades', function (Blueprint $table) {
            $table->bigIncrements('secuencia');
            $table->uuid('id')->unique();
            $table->uuid('responsabilidad_id');
            $table->unsignedBigInteger('responsable_id');
            $table->string('operacion', 30);
            $table->string('motivo');
            $table->dateTime('fecha');
            $table->char('huella', 64);
            $table->json('datos');
            $table->foreign('responsabilidad_id')->references('id')->on('responsabilidades_alumnos')->onDelete('restrict');
            $table->foreign('responsable_id')->references('id')->on('users')->onDelete('restrict');
        });
        Schema::create('roles_responsabilidades', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_user_id');
            $table->unsignedBigInteger('role_period_id')->unique();
            $table->foreign('school_user_id')->references('id')->on('school_user')->onDelete('restrict');
            $table->foreign('role_period_id')->references('id')->on('school_user_role_periods')->onDelete('restrict');
        });
        $permiso = DB::table('permissions')->insertGetId([
            'name' => 'gestionar responsabilidades de alumnos', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (DB::table('roles')->where('name', 'Colegio')->where('guard_name', 'web')->pluck('id') as $rol) {
            DB::table('role_has_permissions')->insert(['role_id' => $rol, 'permission_id' => $permiso]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        throw new RuntimeException('Los vínculos y su auditoría requieren una reversión específica.');
    }
};

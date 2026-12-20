<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('schools', 'estado')) {
            Schema::table('schools', function (Blueprint $table) {
                $table->string('estado', 20)->default('suspendida');
                $table->unsignedBigInteger('version_institucional')->default(1);
            });
            DB::statement("UPDATE schools SET estado = IF(is_active = 1, 'activa', 'suspendida')");
        }
        $restricciones = DB::select("SELECT k.TABLE_NAME, k.COLUMN_NAME, k.CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON k.CONSTRAINT_SCHEMA = r.CONSTRAINT_SCHEMA AND k.CONSTRAINT_NAME = r.CONSTRAINT_NAME
            WHERE k.CONSTRAINT_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME = 'schools' AND r.DELETE_RULE = 'CASCADE'");
        foreach ($restricciones as $fk) {
            DB::statement('ALTER TABLE `'.$fk->TABLE_NAME.'` DROP FOREIGN KEY `'.$fk->CONSTRAINT_NAME.'`, ADD CONSTRAINT `'.$fk->TABLE_NAME.'_institution_restrict` FOREIGN KEY (`'.$fk->COLUMN_NAME.'`) REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE RESTRICT');
        }
        DB::statement('ALTER TABLE schools DROP FOREIGN KEY schools_user_id_foreign, MODIFY user_id BIGINT UNSIGNED NULL, MODIFY is_active TINYINT(1) NOT NULL DEFAULT 0, ADD CONSTRAINT schools_historical_user_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT');
        DB::statement("ALTER TABLE schools ADD CONSTRAINT schools_estado_check CHECK (estado IN ('activa','suspendida','cerrada') AND is_active = (estado = 'activa'))");
        Schema::create('operaciones_instituciones', function (Blueprint $table) {
            $table->bigIncrements('secuencia');
            $table->uuid('id')->unique();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('responsable_id')->nullable();
            $table->string('operacion', 40);
            $table->string('estado_anterior', 20)->nullable();
            $table->string('estado_nuevo', 20);
            $table->unsignedBigInteger('version');
            $table->dateTime('fecha');
            $table->string('motivo');
            $table->char('huella', 64);
            $table->json('datos')->nullable();
            $table->foreign('school_id')->references('id')->on('schools')->onDelete('restrict');
            $table->foreign('responsable_id')->references('id')->on('users')->onDelete('restrict');
        });
        Schema::create('designaciones_administrativas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('destinatario_id');
            $table->unsignedBigInteger('solicitada_por');
            $table->unsignedBigInteger('school_user_id')->nullable();
            $table->char('email_hash', 64);
            $table->string('estado', 20)->default('pendiente');
            $table->string('motivo');
            $table->char('clave_pendiente', 64)->nullable()->unique();
            $table->dateTime('expires_at');
            $table->dateTime('aceptada_at')->nullable();
            $table->char('token_hash', 64)->nullable();
            $table->dateTime('token_expires_at')->nullable();
            $table->unsignedBigInteger('token_version')->nullable();
            $table->timestamps();
            $table->foreign('school_id')->references('id')->on('schools')->onDelete('restrict');
            foreach (['destinatario_id','solicitada_por'] as $campo) {
                $table->foreign($campo)->references('id')->on('users')->onDelete('restrict');
            }
            $table->foreign('school_user_id')->references('id')->on('school_user')->onDelete('restrict');
        });
        foreach (['invitaciones_institucionales','responsabilidades_alumnos'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) { $table->unsignedBigInteger('token_version_institucional')->nullable(); });
        }
        $permiso = DB::table('permissions')->insertGetId(['name' => 'administrar institución', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        foreach (DB::table('roles')->where('name', 'Colegio')->where('guard_name', 'web')->pluck('id') as $rol) {
            DB::table('role_has_permissions')->insert(['role_id' => $rol, 'permission_id' => $permiso]);
        }
        foreach (DB::table('schools')->get() as $escuela) {
            DB::table('operaciones_instituciones')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(), 'school_id' => $escuela->id, 'operacion' => 'estado_legacy',
                'estado_nuevo' => $escuela->estado, 'version' => 1, 'fecha' => now(), 'motivo' => 'Estado observado al incorporar el ciclo institucional',
                'huella' => hash('sha256', 'legacy|'.$escuela->id),
            ]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        throw new RuntimeException('El ciclo institucional requiere una reversión específica que preserve su historial.');
    }
};

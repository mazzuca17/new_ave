<?php

use App\Models\SchoolUser;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        $this->validarAsignacionesExistentes();

        $this->agregarColumnaTeam('roles', 'id');
        $this->agregarColumnaTeam('model_has_roles', 'role_id');
        $this->agregarColumnaTeam('model_has_permissions', 'permission_id');

        if ($this->indiceExiste('roles', 'roles_name_guard_name_unique')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->dropUnique('roles_name_guard_name_unique');
            });
        }
        if (!$this->indiceExiste('roles', 'roles_team_name_guard_unique')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->unique(['team_id', 'name', 'guard_name'], 'roles_team_name_guard_unique');
            });
        }

        $this->recrearClavePivot('model_has_roles', 'role_id', 'model_has_roles_role_id_foreign', 'roles');
        $this->recrearClavePivot('model_has_permissions', 'permission_id', 'model_has_permissions_permission_id_foreign', 'permissions');

        $this->migrarAsignacionesDeRoles();
        $this->migrarAsignacionesDePermisos();
    }

    public function down()
    {
        DB::statement('ALTER TABLE `model_has_roles` DROP PRIMARY KEY');
        DB::statement('ALTER TABLE `model_has_roles` ADD PRIMARY KEY (`role_id`, `model_id`, `model_type`)');
        DB::statement('ALTER TABLE `model_has_permissions` DROP PRIMARY KEY');
        DB::statement('ALTER TABLE `model_has_permissions` ADD PRIMARY KEY (`permission_id`, `model_id`, `model_type`)');

        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique('roles_team_name_guard_unique');
            $table->unique(['name', 'guard_name'], 'roles_name_guard_name_unique');
            $table->dropIndex('roles_team_id_index');
            $table->dropColumn('team_id');
        });

        Schema::table('model_has_roles', function (Blueprint $table) {
            $table->dropIndex('model_has_roles_team_id_index');
            $table->dropColumn('team_id');
        });

        Schema::table('model_has_permissions', function (Blueprint $table) {
            $table->dropIndex('model_has_permissions_team_id_index');
            $table->dropColumn('team_id');
        });
    }

    private function validarAsignacionesExistentes(): void
    {
        $asignaciones = DB::table('model_has_roles as asignacion')
            ->join('roles', 'roles.id', '=', 'asignacion.role_id')
            ->leftJoin('users', function ($join) {
                $join->on('users.id', '=', 'asignacion.model_id')
                    ->where('asignacion.model_type', User::class);
            })
            ->where('asignacion.model_type', User::class)
            ->get(['asignacion.model_id', 'roles.name', 'users.school_id']);

        foreach ($asignaciones as $asignacion) {
            if (!$asignacion->school_id && $asignacion->name !== 'Superadmin') {
                throw new RuntimeException('No se puede migrar un rol institucional sin users.school_id.');
            }

            if ($asignacion->school_id) {
                $membresiaValida = DB::table('school_user')
                    ->where('user_id', $asignacion->model_id)
                    ->where('school_id', $asignacion->school_id)
                    ->where('status', SchoolUser::ESTADO_ACTIVA)
                    ->exists();

                if (!$membresiaValida) {
                    throw new RuntimeException('No se puede migrar un rol sin una membresia institucional activa.');
                }
            }
        }
    }

    private function migrarAsignacionesDeRoles(): void
    {
        $asignaciones = DB::table('model_has_roles as asignacion')
            ->join('roles', 'roles.id', '=', 'asignacion.role_id')
            ->join('users', function ($join) {
                $join->on('users.id', '=', 'asignacion.model_id')
                    ->where('asignacion.model_type', User::class);
            })
            ->where('asignacion.model_type', User::class)
            ->where('roles.name', '!=', 'Superadmin')
            ->get([
                'asignacion.role_id',
                'asignacion.model_id',
                'roles.name',
                'roles.guard_name',
                'roles.display_name',
                'roles.description',
                'users.school_id',
            ]);

        foreach ($asignaciones as $asignacion) {
            $roleId = DB::table('roles')
                ->where('team_id', $asignacion->school_id)
                ->where('name', $asignacion->name)
                ->where('guard_name', $asignacion->guard_name)
                ->value('id');

            if (!$roleId) {
                $roleId = DB::table('roles')->insertGetId([
                    'team_id' => $asignacion->school_id,
                    'name' => $asignacion->name,
                    'display_name' => $asignacion->display_name,
                    'description' => $asignacion->description,
                    'guard_name' => $asignacion->guard_name,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $permisos = DB::table('role_has_permissions')
                    ->where('role_id', $asignacion->role_id)
                    ->get(['permission_id']);

                foreach ($permisos as $permiso) {
                    DB::table('role_has_permissions')->insertOrIgnore([
                        'permission_id' => $permiso->permission_id,
                        'role_id' => $roleId,
                    ]);
                }
            }

            DB::table('model_has_roles')
                ->where('role_id', $asignacion->role_id)
                ->where('model_id', $asignacion->model_id)
                ->where('model_type', User::class)
                ->update([
                    'role_id' => $roleId,
                    'team_id' => $asignacion->school_id,
                ]);
        }
    }

    private function migrarAsignacionesDePermisos(): void
    {
        DB::table('model_has_permissions as asignacion')
            ->leftJoin('users', function ($join) {
                $join->on('users.id', '=', 'asignacion.model_id')
                    ->where('asignacion.model_type', User::class);
            })
            ->where('asignacion.model_type', User::class)
            ->whereNotNull('users.school_id')
            ->update(['asignacion.team_id' => DB::raw('users.school_id')]);
    }

    private function agregarColumnaTeam(string $tableName, string $after): void
    {
        if (!Schema::hasColumn($tableName, 'team_id')) {
            Schema::table($tableName, function (Blueprint $table) use ($after) {
                $table->unsignedBigInteger('team_id')->default(0)->after($after);
            });
        }

        $indexName = $tableName . '_team_id_index';
        if (!$this->indiceExiste($tableName, $indexName)) {
            Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                $table->index('team_id', $indexName);
            });
        }
    }

    private function recrearClavePivot(string $tableName, string $foreignColumn, string $foreignName, string $foreignTable): void
    {
        if (!$this->clavePrimariaTieneTeam($tableName)) {
            if ($this->constraintExiste($tableName, $foreignName)) {
                DB::statement("ALTER TABLE `{$tableName}` DROP FOREIGN KEY `{$foreignName}`");
            }
            DB::statement("ALTER TABLE `{$tableName}` DROP PRIMARY KEY");
            DB::statement("ALTER TABLE `{$tableName}` ADD PRIMARY KEY (`team_id`, `{$foreignColumn}`, `model_id`, `model_type`)");
        }

        if (!$this->constraintExiste($tableName, $foreignName)) {
            DB::statement("ALTER TABLE `{$tableName}` ADD CONSTRAINT `{$foreignName}` FOREIGN KEY (`{$foreignColumn}`) REFERENCES `{$foreignTable}` (`id`) ON DELETE CASCADE");
        }
    }

    private function indiceExiste(string $tableName, string $indexName): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $tableName)
            ->where('index_name', $indexName)
            ->exists();
    }

    private function clavePrimariaTieneTeam(string $tableName): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $tableName)
            ->where('index_name', 'PRIMARY')
            ->where('column_name', 'team_id')
            ->exists();
    }

    private function constraintExiste(string $tableName, string $constraintName): bool
    {
        return DB::table('information_schema.table_constraints')
            ->where('constraint_schema', DB::getDatabaseName())
            ->where('table_name', $tableName)
            ->where('constraint_name', $constraintName)
            ->exists();
    }
};

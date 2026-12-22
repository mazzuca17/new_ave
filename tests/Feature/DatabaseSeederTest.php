<?php

namespace Tests\Feature;

use App\Models\Schools;
use App\Models\User;
use App\Services\InstitutionContextService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\InstitutionTestCase;

class DatabaseSeederTest extends InstitutionTestCase
{
    public function test_seeders_crean_contextos_institucionales_sin_duplicar_registros(): void
    {
        setPermissionsTeamId($this->escuela->id);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame($this->escuela->id, getPermissionsTeamId());

        $administrador = User::where('email', 'colegio_admin@gmail.com')->firstOrFail();
        $escuela = Schools::where('name', 'Colegio Demo')->where('user_id', $administrador->id)->firstOrFail();
        $this->assertNotSame($this->escuela->id, $escuela->id);
        $this->assertDatabaseHas('academic_years', ['school_id' => $escuela->id, 'name' => '2025']);
        $this->assertSame(3, DB::table('orientacion_cursos')->where('school_id', $escuela->id)->count());
        $contexto = app(InstitutionContextService::class);
        $this->assertCount(1, app(\App\Services\CicloInstitucionalService::class)->administradores($escuela));
        $superadmin = User::where('email', 'superadmin@gmail.com')->firstOrFail();
        $this->assertTrue($contexto->esSuperadmin($superadmin));
        $this->assertSame(0, $superadmin->memberships()->count());

        foreach ([
            'colegio_admin@gmail.com' => 'Colegio',
            'alumno@gmail.com' => 'Alumno',
            'alumno2@gmail.com' => 'Alumno',
            'alumno3@gmail.com' => 'Alumno',
            'docente@gmail.com' => 'Docente',
            'docente2@gmail.com' => 'Docente',
            'docente3@gmail.com' => 'Docente',
        ] as $email => $rol) {
            $usuario = User::where('email', $email)->firstOrFail();
            $membresia = $usuario->memberships()->where('school_id', $escuela->id)->firstOrFail();
            $this->assertSame($escuela->id, $usuario->school_id);
            $this->assertSame(1, $membresia->periods()->count());
            $this->assertSame(1, $membresia->rolePeriods()->count());
            $contextos = $contexto->contextosValidos($usuario);
            $this->assertCount(1, $contextos);
            $this->assertSame($rol, $contextos->first()['role']->name);
            $this->assertSame($escuela->id, $contextos->first()['school_id']);
            if ($rol !== 'Colegio') {
                $perfil = $rol === 'Alumno' ? $membresia->student : $membresia->docente;
                $this->assertSame($usuario->id, $perfil->user_id);
                $this->assertSame($escuela->id, $perfil->school_id);
                $this->assertSame('activa', $perfil->periodoAbierto->estado);
                $this->assertNotEmpty($usuario->numero_documento);
            }
        }

        $tablas = ['users', 'schools', 'school_user', 'school_user_periods', 'school_user_role_periods',
            'roles', 'model_has_roles', 'students', 'profesors', 'periodos_perfiles',
            'academic_years', 'orientacion_cursos', 'educational_levels'];
        $datos = [];
        foreach ($tablas as $tabla) {
            $datos[$tabla] = DB::table($tabla)->get()->toArray();
        }
        $this->travel(1)->minutes();
        $this->seed(DatabaseSeeder::class);
        foreach ($tablas as $tabla) {
            $this->assertEquals($datos[$tabla], DB::table($tabla)->get()->toArray(), $tabla);
        }
        $this->assertSame($this->escuela->id, getPermissionsTeamId());
    }
}

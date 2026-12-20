<?php

namespace Tests\Feature;

use App\Http\Controllers\Schools\AlumnosController;
use App\Http\Controllers\Schools\ProfesoresController;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\SchoolUserRolePeriod;
use App\Models\Students;
use App\Models\Profesors;
use App\Models\User;
use App\Services\InstitutionContextService;
use App\Services\InstitutionRoleService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\InstitutionTestCase;

class InstitutionRelationshipsFeatureTest extends InstitutionTestCase
{
    public function test_relaciones_membresias_y_multipertenencia(): void
    {
        $otra = $this->segundaInstitucion();
        $this->asignarRol('Docente', $otra);
        $this->assertCount(2, $this->usuario->memberships);
        $this->assertCount(2, $this->usuario->schools);
        $this->assertCount(2, app(InstitutionContextService::class)->contextosValidos($this->usuario));
    }

    public function test_roles_multiples_y_revocacion_independiente(): void
    {
        $padre = $this->asignarRol('Padre', $this->membresia);
        $this->asignarRol('Colegio', $this->membresia);
        $servicio = app(InstitutionContextService::class);
        $this->assertCount(3, $servicio->contextosValidos($this->usuario));
        app(InstitutionRoleService::class)->revocar($this->usuario, $this->membresia, $padre->id);
        $this->assertCount(2, $servicio->contextosValidos($this->usuario));
        $this->assertSame('activa', $this->membresia->fresh()->status);
        $this->assertDatabaseHas('model_has_roles', ['role_id' => $this->rol->id, 'model_id' => $this->usuario->id]);
        $this->assertDatabaseHas('school_user_role_periods', ['role_id' => $padre->id, 'status' => 'revocada']);
    }

    public function test_vigencia_invalida_solapada_vencida_o_suspendida_no_autoriza(): void
    {
        $servicio = app(InstitutionContextService::class);
        $this->membresia->update(['status' => 'suspendida']);
        $this->assertCount(0, $servicio->contextosValidos($this->usuario));
        $this->membresia->update(['status' => 'activa']);
        $periodo = $this->membresia->rolePeriods()->first();
        $periodo->update(['ends_at' => now()->subMinute()]);
        $this->assertCount(0, $servicio->contextosValidos($this->usuario));
        $periodo->update(['ends_at' => null, 'starts_at' => now()->addDay()]);
        $this->assertCount(0, $servicio->contextosValidos($this->usuario));
    }

    public function test_no_se_duplica_membresia_y_superadmin_es_global(): void
    {
        $global = Role::firstOrCreate(['name' => 'Superadmin', 'guard_name' => 'web', 'team_id' => 0]);
        $this->usuario->assignRole($global);
        $this->assertTrue(app(InstitutionContextService::class)->esSuperadmin($this->usuario));
        $this->expectException(QueryException::class);
        SchoolUser::create(['user_id' => $this->usuario->id, 'school_id' => $this->escuela->id]);
    }

    public function test_bajas_preservan_identidad_perfil_e_historial(): void
    {
        $this->asignarRol('Alumno', $this->membresia);
        $alumno = new Students(['user_id' => $this->usuario->id, 'school_id' => $this->escuela->id, 'school_user_id' => $this->membresia->id]);
        $alumno->dni = $this->usuario->numero_documento;
        $alumno->save();
        $docente = new Profesors(['user_id' => $this->usuario->id, 'school_id' => $this->escuela->id, 'school_user_id' => $this->membresia->id]);
        $docente->dni = $this->usuario->numero_documento;
        $docente->save();
        $periodo = $this->membresia->periods()->first()->id;
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $colegio->givePermissionTo(\App\Services\VigenciaPerfilService::PERMISO);
        $this->actingAs($this->usuario)->withSession($this->contexto($colegio));
        foreach ([['alumnos', $alumno], ['docentes', $docente]] as [$modulo, $perfil]) {
            $this->deleteJson(route('school.'.$modulo.'.destroy', $perfil->id), [
                'motivo' => 'Baja institucional', 'periodo_id' => $perfil->periodos()->sole()->id,
                'operacion_id' => (string) \Illuminate\Support\Str::uuid(), 'context_token' => str_repeat('a', 64),
            ])->assertOk();
        }
        $this->assertDatabaseHas('students', ['id' => $alumno->id]);
        $this->assertDatabaseHas('profesors', ['id' => $docente->id]);
        $this->assertDatabaseHas('users', ['id' => $this->usuario->id]);
        $this->assertDatabaseHas('school_user_periods', ['id' => $periodo, 'status' => 'activa']);
    }

    public function test_http_rechaza_escritura_sin_token_y_pestana_obsoleta(): void
    {
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->postJson('/_pruebas/contexto')->assertStatus(409);
        $this->postJson('/_pruebas/contexto', ['context_token' => 'obsoleto'])->assertStatus(409);
        $this->assertSame('Prueba transaccional', $this->escuela->fresh()->description);
        $this->postJson('/_pruebas/contexto', $this->camposContexto())->assertOk();
        $this->assertSame('Escritura autorizada', $this->escuela->fresh()->description);
    }

    public function test_http_invalida_contexto_revocado_en_sesion_preexistente(): void
    {
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->getJson('/_pruebas/contexto')->assertOk();
        app(InstitutionRoleService::class)->revocar($this->usuario, $this->membresia, $this->rol->id);
        $this->postJson('/_pruebas/contexto', $this->camposContexto())->assertForbidden();
        $this->assertSame('Prueba transaccional', $this->escuela->fresh()->description);
    }

    public function test_relaciones_de_escuela_y_membresia_exponen_las_claves_correctas(): void
    {
        $this->assertTrue($this->membresia->user->is($this->usuario));
        $this->assertTrue($this->membresia->school->is($this->escuela));
        $this->assertTrue($this->escuela->memberships->first()->is($this->membresia));
        $this->assertTrue($this->escuela->users->first()->is($this->usuario));
        $this->assertTrue($this->membresia->periods->first()->membership->is($this->membresia));
        $this->assertTrue($this->membresia->rolePeriods->first()->role->is($this->rol));
    }

    public function test_periodos_solapados_y_fechas_invertidas_son_rechazados(): void
    {
        foreach ([
            ['starts_at' => now()->addDay(), 'ends_at' => now()],
            ['starts_at' => now()],
            ['status' => 'finalizada'],
            ['status' => 'inexistente'],
        ] as $datos) {
            foreach (['membresia', 'rol'] as $tipo) {
                try {
                    $tipo === 'membresia'
                        ? SchoolUserPeriod::crearVigencia($this->membresia, $datos)
                        : SchoolUserRolePeriod::crearVigencia($this->membresia, $this->rol->id, $datos);
                    $this->fail('El periodo invalido fue aceptado.');
                } catch (\InvalidArgumentException $e) {
                    $this->assertNotEmpty($e->getMessage());
                }
            }
        }
        $this->assertSame(1, $this->membresia->periods()->count());
        $this->assertSame(1, $this->membresia->rolePeriods()->count());
    }

    public function test_check_role_no_usa_roles_de_otro_contexto_para_usuario_persistente(): void
    {
        $otra = $this->segundaInstitucion();
        $this->asignarRol('Padre', $otra);
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->get('/_pruebas/padre')->assertForbidden();
        $this->get('/_pruebas/docente')->assertOk();
    }

    public function test_superadmin_solo_puede_usar_el_rol_global_explicito(): void
    {
        $institucional = Role::firstOrCreate(['name' => 'Superadmin', 'guard_name' => 'web', 'team_id' => $this->escuela->id]);
        DB::table('model_has_roles')->insert(['role_id' => $institucional->id, 'team_id' => $this->escuela->id, 'model_type' => User::class, 'model_id' => $this->usuario->id]);
        SchoolUserRolePeriod::crearVigencia($this->membresia, $institucional->id, ['starts_at' => now()]);
        $this->assertFalse(app(InstitutionContextService::class)->esSuperadmin($this->usuario));
        $rol = Role::firstOrCreate(['name' => 'Superadmin', 'guard_name' => 'web', 'team_id' => 0]);
        $this->usuario->assignRole($rol);
        $this->actingAs($this->usuario)->get('/_pruebas/superadmin')->assertOk();
        $this->get('/_pruebas/docente')->assertForbidden();
    }

    public function test_restauracion_del_team_y_limpieza_de_relaciones_al_finalizar_request(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(0);
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->getJson('/_pruebas/contexto')->assertOk()->assertJson(['team' => $this->escuela->id]);
        $this->assertSame(0, getPermissionsTeamId());
        $this->assertFalse($this->usuario->relationLoaded('roles'));
        $this->assertFalse($this->usuario->relationLoaded('permissions'));
        $this->get('/_pruebas/padre')->assertForbidden();
        $this->assertSame(0, getPermissionsTeamId());
    }

    public function test_contexto_legacy_incompatible_es_bloqueado_por_http(): void
    {
        $otra = $this->segundaInstitucion();
        $rol = $this->asignarRol('Docente', $otra);
        $this->actingAs($this->usuario)->withSession($this->contexto($rol, $otra));
        $this->get('/_pruebas/contexto')->assertForbidden();
        $this->assertSame($this->escuela->id, $this->usuario->fresh()->school_id);
    }

    public function test_membresia_activa_es_aceptada_por_ensure_institution(): void
    {
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->get('/_pruebas/contexto')->assertOk();
        $this->membresia->update(['status' => 'suspendida']);
        $this->get('/_pruebas/contexto')->assertForbidden();
    }

    public function test_contexto_unico_se_establece_automaticamente_en_http(): void
    {
        $this->actingAs($this->usuario)->get('/_pruebas/contexto')->assertOk();
        $this->assertSame($this->rol->id, session(InstitutionContextService::SESSION_ROLE));
        $this->assertSame($this->escuela->id, session(InstitutionContextService::SESSION_SCHOOL));
        $this->assertNotEmpty(session(InstitutionContextService::SESSION_TOKEN));
    }

    public function test_rol_activo_correcto_es_el_unico_aceptado_por_check_role(): void
    {
        $padre = $this->asignarRol('Padre', $this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto($padre));
        $this->get('/_pruebas/padre')->assertOk();
        $this->get('/_pruebas/docente')->assertForbidden();
    }
}

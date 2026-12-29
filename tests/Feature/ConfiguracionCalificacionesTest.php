<?php

namespace Tests\Feature;

use App\Models\AcademicPeriods;
use App\Models\GradingSchemes;
use App\Services\CicloInstitucionalService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\InstitutionTestCase;

class ConfiguracionCalificacionesTest extends InstitutionTestCase
{
    private $numerico = [
        'name' => 'Escala anual', 'escala' => 'numerica', 'modalidad' => 'simple',
        'min_grade' => 0, 'max_grade' => 10, 'passing_grade' => 6,
        'decimales' => 1, 'redondeo' => 'arriba',
    ];

    private $conceptual = [
        'name' => 'Desempeño', 'escala' => 'conceptual', 'modalidad' => 'ponderado',
        'valores' => [
            ['valor' => 'S', 'label' => 'Suficiente', 'aprueba' => 1],
            ['valor' => 'I', 'label' => 'Insuficiente', 'aprueba' => 0],
        ],
        'ponderaciones' => [
            ['nombre' => 'Trabajo', 'porcentaje' => 33.33],
            ['nombre' => 'Examen', 'porcentaje' => 66.67],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $colegio = Role::firstOrCreate(['name' => 'Colegio', 'team_id' => 0, 'guard_name' => 'web']);
        $colegio->givePermissionTo(CicloInstitucionalService::PERMISO_ADMINISTRAR);
        setPermissionsTeamId(0);
        $this->rol = $this->asignarRol('Colegio', $this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto());
    }

    public function test_crea_edita_y_desactiva_esquemas_sin_convertir_conceptos(): void
    {
        $this->get(route('school.grading_schemes.create'))->assertOk();
        foreach ([$this->numerico, $this->conceptual] as $datos) {
            $this->post(route('school.grading_schemes.store'), $this->camposContexto() + $datos)
                ->assertRedirect(route('school.grading_schemes.index'));
        }
        $esquemas = GradingSchemes::where('school_id', $this->escuela->id)->orderBy('id')->get();
        $this->assertCount(2, $esquemas);
        [$numerico, $conceptual] = $esquemas;
        $this->assertEquals(6, $numerico->passing_grade);
        $this->assertEquals(1, $numerico->decimales);
        $this->assertSame('arriba', $numerico->redondeo);
        $this->assertEquals(1, $conceptual->detalles->firstWhere('valor', 'S')->aprueba);
        $this->assertEquals(0, $conceptual->detalles->firstWhere('valor', 'I')->aprueba);
        $this->assertNull($numerico->ponderaciones);
        $this->assertNull($conceptual->min_grade);
        $this->assertNull($conceptual->passing_grade);
        $this->assertSame($this->conceptual['ponderaciones'], $conceptual->ponderaciones);
        $this->assertNull($conceptual->detalles->first()->from);
        $this->get(route('school.grading_schemes.index'))->assertOk()->assertSee('Desempeño');
        $this->get(route('school.grading_schemes.show', $conceptual))->assertOk()->assertSee('Suficiente');
        $this->get(route('school.grading_schemes.edit', $conceptual))->assertOk()->assertSee('Trabajo');
        $datos = $this->conceptual;
        $datos['valores'][0]['label'] = 'Logrado';
        $this->put(route('school.grading_schemes.update', $conceptual), $this->camposContexto() + $datos)
            ->assertRedirect(route('school.grading_schemes.index'));
        $this->assertSame(2, $conceptual->detalles()->where('status', 'inactivo')->count());
        $this->delete(route('school.grading_schemes.destroy', $conceptual), $this->camposContexto())->assertRedirect();
        $this->assertFalse($conceptual->fresh()->activo);
        $this->get(route('school.grading_schemes.show', $conceptual))->assertOk()->assertSee('Logrado');
        $this->get(route('school.grading_schemes.edit', $conceptual))->assertNotFound();
        $this->get(route('school.grading_schemes.index'))->assertSee('Reactivar');
        $this->patch(route('school.grading_schemes.reactivar', $conceptual), $this->camposContexto())->assertRedirect();
        $this->assertTrue($conceptual->fresh()->activo);
        $this->assertSame(2, $conceptual->detalles()->where('status', 'inactivo')->count());
        $this->get(route('school.grading_schemes.edit', $conceptual))->assertOk();
    }

    public function test_rechaza_escalas_y_ponderaciones_invalidas(): void
    {
        $url = route('school.grading_schemes.store');
        foreach (['max_grade' => 0, 'passing_grade' => 11, 'min_grade' => -0.001] as $campo => $valor) {
            $this->post($url, $this->camposContexto() + [$campo => $valor] + $this->numerico)
                ->assertSessionHasErrors($campo);
        }
        $datos = $this->conceptual;
        $datos['valores'][1]['valor'] = 's';
        $this->post($url, $this->camposContexto() + $datos)
            ->assertSessionHasErrors(['valores.1.valor' => 'El campo valor debe ser único.']);
        foreach ([0 => 'ponderaciones.0.porcentaje', 40 => 'ponderaciones', 101 => 'ponderaciones.0.porcentaje'] as $valor => $campo) {
            $datos = $this->conceptual;
            $datos['ponderaciones'][0]['porcentaje'] = $valor;
            $this->post($url, $this->camposContexto() + $datos)->assertSessionHasErrors($campo);
        }
        $this->assertDatabaseMissing('grading_schemes', ['school_id' => $this->escuela->id]);
    }

    public function test_periodos_por_ciclo_y_proteccion_de_calificaciones(): void
    {
        $ciclo = $this->crearCursoCiclo($this->escuela->id)->academic_year_id;
        $datos = $this->camposContexto() + [
            'academic_years_id' => $ciclo, 'name' => 'Primer tramo', 'orden' => 1,
            'start_date' => '2026-03-01', 'end_date' => '2026-04-30',
        ];
        $url = route('school.academic_periods.store');
        $this->post($url, $datos)->assertRedirect(route('school.academic_periods.index'));
        $this->post($url, $datos)->assertSessionHasErrors('orden');
        $this->post($url, ['orden' => 2, 'end_date' => '2026-02-28'] + $datos)
            ->assertSessionHasErrors(['end_date' => 'La fecha de finalización debe ser igual o posterior a la fecha de inicio.']);
        $this->post($url, ['orden' => 2, 'end_date' => '2027-01-01'] + $datos)->assertSessionHasErrors('fechas');
        $periodo = AcademicPeriods::where('academic_years_id', $ciclo)->firstOrFail();
        $editar = route('school.academic_periods.update', $periodo);
        $this->put($editar, ['academic_years_id' => $ciclo + 1] + $datos)->assertSessionHasErrors('academic_years_id');
        $this->put($editar, ['name' => 'Bimestre'] + $datos)->assertRedirect(route('school.academic_periods.index'));
        $this->get(route('school.academic_periods.index'))->assertOk()->assertSee('Bimestre');
        $otro = $this->crearCursoCiclo($this->escuela->id)->academic_year_id;
        $this->get(route('school.academic_periods.index', ['ciclo' => $otro]))->assertOk()->assertDontSee('Bimestre');
        $this->get(route('school.academic_periods.index', ['ciclo' => $ciclo]))->assertSee($editar);
        DB::table('grades')->insert([
            'student_id' => 1, 'academic_year_course_materia_id' => 1,
            'academic_period_id' => $periodo->id, 'grade_value' => 8, 'observations' => '',
        ]);
        $this->put($editar, $datos)->assertSessionHasErrors('periodo');
        $this->assertSame('Bimestre', $periodo->fresh()->name);
        $this->get(route('school.academic_periods.index', ['ciclo' => $ciclo]))
            ->assertSee('Edición bloqueada')->assertDontSee($editar);
    }

    public function test_impide_acceso_a_otra_institucion(): void
    {
        $otra = $this->segundaInstitucion();
        $ciclo = $this->crearCursoCiclo($otra->school_id)->academic_year_id;
        $periodo = new AcademicPeriods(['name' => 'Ajeno', 'type' => 'personalizado', 'orden' => 1,
            'start_date' => '2026-03-01', 'end_date' => '2026-04-30']);
        $periodo->academic_years_id = $ciclo;
        $periodo->save();
        $esquema = new GradingSchemes(['name' => 'Ajeno', 'use_letter_range' => false]);
        $esquema->school_id = $otra->school_id;
        $esquema->save();
        $datos = $this->camposContexto() + $this->numerico;
        $this->get(route('school.grading_schemes.index'))->assertOk()->assertDontSee('Ajeno');
        $this->get(route('school.academic_periods.index'))->assertOk()->assertDontSee('Ajeno');
        $this->get(route('school.grading_schemes.show', $esquema))->assertNotFound();
        $this->put(route('school.grading_schemes.update', $esquema), $datos)->assertNotFound();
        $this->delete(route('school.grading_schemes.destroy', $esquema), $datos)->assertNotFound();
        $esquema->activo = false;
        $esquema->save();
        $this->patch(route('school.grading_schemes.reactivar', $esquema), $datos)->assertNotFound();
        $this->get(route('school.academic_periods.index', ['ciclo' => $ciclo]))->assertNotFound();
        $this->post(route('school.academic_periods.store'), $datos + ['academic_years_id' => $ciclo])->assertNotFound();
        $this->put(route('school.academic_periods.update', $periodo), $datos)->assertNotFound();
    }

    public function test_exige_permiso_de_administracion(): void
    {
        $this->rol->revokePermissionTo(CicloInstitucionalService::PERMISO_ADMINISTRAR);
        $this->usuario->unsetRelation('roles');
        $this->assertAuthenticatedAs($this->usuario);
        $this->patch(route('school.grading_schemes.reactivar', 1), $this->camposContexto())->assertForbidden();
        foreach (['grading_schemes', 'academic_periods'] as $recurso) {
            $this->get(route("school.$recurso.index"))->assertForbidden()->assertSee('Acceso denegado');
            $this->post(route("school.$recurso.store"), $this->camposContexto())->assertForbidden();
        }
    }
}

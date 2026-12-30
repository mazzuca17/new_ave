<?php

namespace Tests\Feature;

use App\Models\GradingSchemes;
use Illuminate\Support\Facades\DB;
use Tests\InstitutionTestCase;

class CargaCalificacionesTest extends InstitutionTestCase
{
    private $datos;
    private $alumno;
    private $esquema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $institucion = $this->escuela->id;
        $curso = $this->crearCursoCiclo($institucion);
        $materia = DB::table('materias')->insertGetId([
            'school_id' => $institucion, 'curso_id' => $curso->course_id, 'nombre' => 'Matemática', 'code_materia' => 'MAT',
        ]);
        $docente = \App\Models\Profesors::create([
            'user_id' => $this->usuario->id, 'school_id' => $institucion, 'school_user_id' => $this->membresia->id,
        ]);
        DB::table('subject_teacher')->insert(['teacher_id' => $docente->id, 'subject_courses_id' => $materia]);
        $alumno = \App\Models\User::create([
            'name' => 'Estudiante de prueba', 'email' => uniqid('alumno-').'@example.test', 'password' => bcrypt('clave-de-prueba'),
        ]);
        $membresia = \App\Models\SchoolUser::create([
            'user_id' => $alumno->id, 'school_id' => $institucion, 'status' => \App\Models\SchoolUser::ESTADO_ACTIVA,
        ]);
        $this->alumno = \App\Models\Students::create([
            'user_id' => $alumno->id, 'school_id' => $institucion, 'school_user_id' => $membresia->id,
        ])->id;
        DB::table('student_enrollments')->insert([
            'academic_year_course_id' => $curso->id, 'student_id' => $this->alumno, 'status' => 'cursando',
        ]);
        $this->datos = $this->camposContexto() + [
            'materia_ciclo' => DB::table('subject_academic_courses')->insertGetId([
                'academic_year_course_id' => $curso->id, 'materia_id' => $materia,
            ]),
            'periodo' => DB::table('academic_periods')->insertGetId([
                'academic_years_id' => $curso->academic_year_id, 'name' => 'Primero', 'type' => 'personalizado',
                'start_date' => '2026-03-01', 'end_date' => '2026-06-30', 'orden' => 1,
            ]),
        ];
        $this->esquema = new GradingSchemes([
            'name' => 'Numérico', 'activo' => true, 'use_letter_range' => false, 'min_grade' => 0, 'max_grade' => 10,
            'modalidad' => 'ponderado', 'ponderaciones' => [['nombre' => 'Trabajo', 'porcentaje' => 100]],
        ]);
        $this->esquema->school_id = $institucion;
        $this->esquema->save();
    }

    private function archivo(array $filas, $formato)
    {
        ob_start();
        \App\Services\ArchivoCalificaciones::descargar($filas, $formato)->sendContent();
        return ob_get_clean();
    }

    private function importar($contenido, $formato, $confirmacion = null)
    {
        return $this->postJson('/docente/calificaciones/importar', $this->datos + [
            'archivo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('notas.'.$formato, $contenido),
            'confirmacion' => $confirmacion,
        ]);
    }

    public function test_publicaciones_y_boletines(): void
    {
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->esquema->update(['passing_grade' => 6, 'decimales' => 1, 'redondeo' => 'truncar']);
        $curso = DB::table('subject_academic_courses')->find($this->datos['materia_ciclo'])->academic_year_course_id;
        $grupo = $curso.'-'.$this->datos['periodo'];
        $evaluacion = $this->evaluacion('Trabajo');
        $notas = [$this->nota($evaluacion, '7')];
        for ($i = 1; $i < 30; $i++) {
            $usuario = \App\Models\User::create([
                'name' => 'Estudiante '.$i, 'email' => uniqid('alumno-').'@example.test', 'password' => bcrypt('clave-de-prueba'),
            ]);
            $membresia = \App\Models\SchoolUser::create([
                'user_id' => $usuario->id, 'school_id' => $this->escuela->id, 'status' => \App\Models\SchoolUser::ESTADO_ACTIVA,
            ]);
            $id = DB::table('students')->insertGetId([
                'user_id' => $usuario->id, 'school_id' => $this->escuela->id, 'school_user_id' => $membresia->id,
            ]);
            DB::table('student_enrollments')->insert([
                'academic_year_course_id' => $curso, 'student_id' => $id, 'status' => 'cursando',
            ]);
            $notas[] = ['alumno' => $id] + $notas[0];
        }
        $estudiante = \App\Models\Students::find($this->alumno);
        $estudiante->user->forceFill(['email_verified_at' => now(), 'fecha_nacimiento' => '2014-01-01', 'school_id' => $this->escuela->id])->save();
        \App\Models\SchoolUserPeriod::crearVigencia($estudiante->membership, ['starts_at' => now()->subDay()]);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Alumno', 'team_id' => $this->escuela->id, 'guard_name' => 'web']);
        app(\App\Services\InstitutionRoleService::class)->asignar($estudiante->user, $estudiante->membership, 'Alumno');
        $rolAlumno = \Spatie\Permission\Models\Role::where('team_id', $this->escuela->id)->where('name', 'Alumno')->firstOrFail();
        $this->guardar($notas)->assertOk();
        $this->get('/calificaciones')->assertOk()->assertSee('Borrador');
        $this->get('/calificaciones?formato=pdf')->assertOk();
        $this->postJson('/docente/calificaciones/cierre', $this->datos + ['huella' => $this->revision()])->assertRedirect();
        $this->cambiarRol($colegio);
        $permiso = \App\Services\ResponsabilidadAlumnoService::PERMISO;
        $colegio->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Padre', 'team_id' => 0, 'guard_name' => 'web']);
        $padre = \App\Models\User::create([
            'name' => 'Responsable', 'email' => uniqid().'@example.test', 'password' => bcrypt('clave-de-prueba'),
            'fecha_nacimiento' => '1980-01-01',
        ]);
        $padre->forceFill(['email_verified_at' => now()])->save();
        $referencia = $this->postJson(route('school.responsabilidades.solicitar'), [
            'student_id' => $this->alumno, 'email' => $padre->email,
            'parentesco_declarado' => 'sin_parentesco', 'context_token' => str_repeat('a', 64),
        ])->assertStatus(202)->json('referencia');
        $r = \App\Models\ResponsabilidadAlumno::findOrFail($referencia);
        $this->postJson(route('school.responsabilidades.operar', $r->id), [
            'operacion' => 'aprobar', 'motivo' => 'Decisión de prueba', 'operacion_id' => (string) \Illuminate\Support\Str::uuid(),
            'version' => app(\App\Services\ResponsabilidadAlumnoService::class)->version($r), 'context_token' => str_repeat('a', 64),
            'tipo_verificacion' => 'Revisión presencial', 'referencia_interna' => 'REF-INTERNA',
        ])->assertOk();
        $this->actingAs($padre)->withSession(['institution_context' => []]);
        $this->get(route('responsabilidades.index'))->assertOk();
        $datos = ['accion' => 'aceptar', 'context_token' => session(\App\Services\InstitutionContextService::SESSION_TOKEN)];
        $token = $this->post(route('responsabilidades.preparar', $r->id), $datos)->assertOk()->viewData('token');
        $this->postJson(route('responsabilidades.responder', $r->id), $datos + ['token' => $token])->assertOk();
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->get('/calificaciones')->assertSee('Cerrado pendiente de publicación');
        $this->get('/calificaciones?formato=boletin&grupo='.$grupo.'&version=0&alumno='.$this->alumno)->assertOk();
        $this->get('/calificaciones?formato=csv')->assertOk();
        $this->get('/calificaciones?formato=xlsx')->assertOk();
        $this->postJson('/calificaciones', $this->datos + ['accion' => 'publicacion', 'grupo' => $grupo, 'ultimo' => 0])->assertRedirect();
        $this->postJson('/calificaciones', $this->datos + ['accion' => 'publicacion', 'grupo' => $grupo, 'ultimo' => 0])->assertStatus(409);
        $this->assertSame(1, $padre->notifications()->where('data', 'like', '%publicacion%')->count());
        $url = '/calificaciones?formato=boletin&grupo='.$grupo.'&version=1';
        $this->get('/calificaciones')->assertOk()->assertSee('Publicado · Versión 1')
            ->assertViewHas('filas', fn ($filas) => $filas->first()['version'] === 1);
        $this->assertStringContainsString('/Count 30', $this->get($url)->assertOk()->getContent());
        $this->get($url.'&alumno='.$this->alumno)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->postJson('/school/cierres/reapertura', $this->datos + ['motivo' => 'Rectificación'])->assertRedirect();
        $this->get('/calificaciones')->assertSee('En revisión · Versión 1 publicada');
        $this->get($url)->assertOk();
        $this->postJson('/calificaciones', $this->datos + ['accion' => 'visibilidad_cursada', 'visible' => 1])->assertRedirect();
        $this->actingAs($estudiante->user)->withSession($this->contexto($rolAlumno, $estudiante->membership));
        $consulta = $this->get('/calificaciones')->assertSee('Publicado · Versión 1')->assertDontSee('En revisión')
            ->assertSee('Ver boletín')->assertDontSee('name="alumno"', false);
        $consolidado = route('consultas.calificaciones', $consulta->viewData('seleccion') + ['formato' => 'consolidado']);
        $this->get($consolidado)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($consolidado.'&etapa=Primero')->assertOk();
        $this->get($consolidado.'&etapa=Anual')->assertNotFound();
        $this->get($consolidado.'&alumno='.$id)->assertForbidden();
        $this->get('/calificaciones')->assertOk()->assertSee('Estudiante de prueba')->assertDontSee('Estudiante 1');
        $this->get($url.'&alumno='.$this->alumno)->assertOk();
        $this->get($url)->assertForbidden();
        $this->get($url.'&alumno='.$id)->assertForbidden();
        $this->get('/calificaciones?formato=pdf')->assertForbidden();
        $this->actingAs($padre)->withSession(['institution_context' => []]);
        $this->get($consolidado)->assertOk();
        $this->get('/calificaciones')->assertOk()->assertSee('Estudiante de prueba')->assertDontSee('Estudiante 1');
        $this->get($url.'&alumno='.$this->alumno)->assertOk();
        $this->get($url.'&alumno='.$id)->assertForbidden();
        DB::table('periodos_responsabilidades')->where('responsabilidad_id', $r->id)->update(['fin' => now()]);
        $this->get($consolidado)->assertForbidden();
        $this->get($url.'&alumno='.$this->alumno)->assertForbidden();
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $historial = app(\App\Services\ConsultasCalificacionesService::class)->historial($this->escuela->id);
        $this->postJson('/calificaciones', $this->datos + [
            'accion' => 'retiro_publicacion', 'grupo' => $grupo, 'ultimo' => $historial->where('grupo', $grupo)->last()->id,
            'motivo' => 'Revisión de resultados',
        ])->assertRedirect();
        $this->get('/calificaciones')->assertSee('Retirado · Versión 1');
        $this->get($url)->assertOk();
        $this->actingAs($estudiante->user)->withSession($this->contexto($rolAlumno, $estudiante->membership));
        $this->get($url.'&alumno='.$this->alumno)->assertForbidden();
        $this->get('/calificaciones')->assertViewHas('filas', fn ($filas) => $filas->isEmpty());
        $this->get($consolidado)->assertNotFound();
        $otra = $this->segundaInstitucion();
        $rolOtra = $this->asignarRol('Colegio', $otra);
        $this->actingAs($this->usuario)->withSession($this->contexto($rolOtra, $otra));
        $this->get($url)->assertForbidden();
    }

    public function test_intercambio_calificaciones(): void
    {
        $id = $this->evaluacion('Exposición');
        $this->guardar([$this->nota($id, '8')])->assertOk();
        foreach (['csv', 'xlsx'] as $formato) {
            $contenido = $this->get('/docente/calificaciones/exportar?'.http_build_query(
                $this->datos + compact('formato') + ['plantilla'=>1]
            ))->assertOk()->streamedContent();
            $filas = \App\Services\ArchivoCalificaciones::leer($contenido, $formato);
            $this->importar($contenido, $formato)->assertOk()->assertJsonPath('cantidad', 0);
            if ($formato === 'xlsx') {
                [$tabla, $detalle, $meta] = $filas['hojas'];
                $this->assertStringContainsString('Exposición', $tabla[2][1]);
                $filas = [
                    'Calificaciones' => ['titulo' => 'Notas', 'subtitulo' => 'Curso', 'tabla' => array_slice($tabla, 2)],
                    'Detalle' => ['titulo' => 'Detalle', 'subtitulo' => 'Curso', 'tabla' => array_slice($detalle, 2)],
                    'Metadatos' => ['tabla' => $meta],
                ];
                $notas = &$filas['Calificaciones']['tabla'][1][1];
                $observaciones = &$filas['Detalle']['tabla'][1][4];
            } else {
                $this->assertStringContainsString('Exposición', $filas[0][2]);
                $notas = &$filas[1][2];
                $observaciones = &$filas[1][4];
            }
            $notas = '11';
            $this->importar($this->archivo($filas, $formato), $formato)->assertOk()->assertJsonPath('errores', 1);
            $notas = '7,25';
            $observaciones = 'Revisión '.$formato;
            $archivo = $this->archivo($filas, $formato);
            $token = $this->importar($archivo, $formato)->assertOk()->assertJsonPath('cantidad', 1)->json('confirmacion');
            $this->importar($archivo, $formato, $token)->assertOk();
            $this->importar($archivo, $formato, $token)->assertStatus(409);
        }
        $this->importar('invalido', 'xlsx')->assertStatus(422);
        $this->importar('invalido', 'csv')->assertStatus(422);
    }

    public function test_plantilla_conceptual_y_duplicados(): void
    {
        $this->esquema->update(['use_letter_range' => true, 'min_grade' => null, 'max_grade' => null]);
        $this->esquema->detalles()->create(['valor' => 'B', 'label' => 'Bien', 'status' => 'activo']);
        $this->evaluacion('Trabajo');
        $url = '/docente/calificaciones/exportar?'.http_build_query($this->datos + ['formato'=>'csv', 'plantilla'=>1]);
        $filas = \App\Services\ArchivoCalificaciones::leer($this->get($url)->assertOk()->streamedContent(), 'csv');
        $filas[1][2] = 'B';
        $duplicadas = $filas;
        $duplicadas[] = $filas[1];
        $this->importar($this->archivo($duplicadas, 'csv'), 'csv')->assertOk()->assertJsonPath('confirmacion', null);
        $archivo = $this->archivo($filas, 'csv');
        $token = $this->importar($archivo, 'csv')->assertOk()->assertJsonPath('cantidad', 1)->json('confirmacion');
        $this->importar($archivo, 'csv', $token)->assertOk();
        $filas = \App\Services\ArchivoCalificaciones::leer($this->get($url)->streamedContent(), 'csv');
        $filas[1][3] = 'Ausente';
        $archivo = $this->archivo($filas, 'csv');
        $token = $this->importar($archivo, 'csv')->assertOk()->assertJsonPath('cantidad', 1)->json('confirmacion');
        $this->importar($archivo, 'csv', $token)->assertOk();
    }

    private function evaluacion($nombre, $criterio = 'Trabajo')
    {
        return $this->postJson('/docente/calificaciones/evaluaciones', $this->datos + [
            'esquema' => $this->esquema->id, 'nombre' => $nombre, 'criterio' => $criterio,
        ])->assertCreated()->json('id');
    }

    private function guardar(array $notas)
    {
        return $this->postJson('/docente/calificaciones', $this->datos + ['notas' => $notas]);
    }

    private function nota($evaluacion, $valor, $version = 0)
    {
        return ['alumno' => $this->alumno, 'evaluacion' => $evaluacion, 'valor' => $valor, 'version' => $version];
    }

    private function cambiarRol($rol)
    {
        $this->rol = $rol;
        $this->withSession($this->contexto());
        $this->datos = $this->camposContexto() + $this->datos;
    }

    private function revision()
    {
        return $this->get('/docente/calificaciones?'.http_build_query($this->datos))
            ->assertOk()->viewData('resumen')['huella'];
    }

    public function test_plazos_prorrogas_y_avisos_calificaciones(): void
    {
        $docente = $this->rol;
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $evaluacion = $this->evaluacion('Trabajo');
        $configurar = function ($politica, $limite, $inicio = null) use ($colegio, $docente) {
            $this->cambiarRol($colegio);
            $this->postJson('/school/cierres/configurar', $this->datos + [
                'politica' => $politica, 'limite_carga' => $limite, 'inicio_carga' => $inicio,
                'permitir_pendientes' => false,
            ])->assertRedirect();
            $this->cambiarRol($docente);
        };
        $ayer = today()->subDay()->toDateString();
        $mañana = today()->addDay()->toDateString();
        $configurar('estricta', $mañana, $mañana);
        $this->guardar([$this->nota($evaluacion, '7')])->assertStatus(422);
        $servicio = app(\App\Services\CierresCalificacionesService::class);
        $servicio->recordatorios();
        $servicio->recordatorios();
        $this->assertSame(1, DB::table('operaciones_calificaciones')->where('accion', 'recordatorio')->count());
        $this->assertSame(1, DB::table('notifications')->where('type', \App\Notifications\CalificacionesNotification::class)->count());
        $configurar('estricta', $ayer);
        $this->guardar([$this->nota($evaluacion, '7')])->assertStatus(422);
        $servicio->recordatorios();
        $servicio->recordatorios();
        $this->assertSame(1, DB::table('operaciones_calificaciones')->where('accion', 'pendiente')->count());
        $configurar('flexible', $ayer);
        $this->guardar([$this->nota($evaluacion, '7')])->assertOk();
        $configurar('excepciones', $ayer);
        foreach (['rechazo', 'aprobacion'] as $decision) {
            $this->guardar([$this->nota($evaluacion, '8', 1)])->assertStatus(422);
            $solicitud = $this->datos + ['motivo' => 'Ausencia'];
            $this->postJson('/docente/calificaciones/solicitud', $solicitud)->assertRedirect();
            $this->postJson('/docente/calificaciones/solicitud', $solicitud)->assertStatus(422);
            $this->cambiarRol($colegio);
            $datos = $this->datos + [
                'solicitud_id' => DB::table('operaciones_calificaciones')->where('accion', 'solicitud')->max('id'),
                'decision' => $decision, 'motivo' => 'Revisión', 'fecha_limite' => $mañana,
            ];
            $this->postJson('/school/cierres/resolver', $datos)->assertRedirect();
            $this->postJson('/school/cierres/resolver', $datos)->assertStatus(422);
            $this->cambiarRol($docente);
        }
        $this->guardar([$this->nota($evaluacion, '8', 1)])->assertOk();
    }

    public function test_periodos_simultaneos_calificaciones(): void
    {
        $primero = $this->datos['periodo'];
        $periodo = (array) DB::table('academic_periods')->find($primero);
        unset($periodo['id']);
        $this->datos['periodo'] = DB::table('academic_periods')->insertGetId(array_merge($periodo, [
            'name' => 'Segundo', 'orden' => 2, 'start_date' => '2026-07-01', 'end_date' => '2026-12-20',
            'permitir_pendientes' => true,
        ]));
        $this->postJson('/docente/calificaciones/cierre', $this->datos + ['huella' => $this->revision()])->assertRedirect();
        $this->postJson('/docente/calificaciones/evaluaciones', $this->datos + [
            'esquema' => $this->esquema->id, 'nombre' => 'Trabajo', 'criterio' => 'Trabajo',
        ])->assertStatus(422);
        $this->datos['periodo'] = $primero;
        $this->evaluacion('Trabajo');
    }

    public function test_cierres_y_reapertura_calificaciones(): void
    {
        $docente = $this->rol;
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->esquema->update(['passing_grade' => 6, 'decimales' => 1, 'redondeo' => 'truncar']);
        $evaluacion = $this->evaluacion('Trabajo');
        $url = '/docente/calificaciones/cierre';
        $datos = $this->datos + ['huella' => $this->revision()];
        $this->postJson($url, $datos)->assertStatus(422);
        $this->guardar([$this->nota($evaluacion, '7')])->assertOk();
        $this->postJson($url, $datos)->assertStatus(422);
        $this->postJson($url, $this->datos + ['huella' => $this->revision()])->assertRedirect();
        $this->guardar([$this->nota($evaluacion, '8', 1)])->assertStatus(422);
        $this->cambiarRol($colegio);
        $this->get('/school/cierres?'.http_build_query($this->datos))->assertOk()->assertSee('Matemática')->assertSee('<td>Prueba institucional</td>', false);
        $this->postJson('/school/cierres/general', $this->datos)->assertRedirect();
        $this->postJson('/school/cierres/reapertura', $this->datos)->assertStatus(422);
        $this->postJson('/school/cierres/reapertura', $this->datos + ['motivo' => 'Rectificación'])->assertRedirect();
        $this->postJson('/school/cierres/general', $this->datos)->assertStatus(422);
        $this->cambiarRol($docente);
        $this->guardar([$this->nota($evaluacion, '8', 1)])->assertOk();
        $this->postJson($url, $this->datos + ['huella' => $this->revision()])->assertRedirect();
        $this->cambiarRol($colegio);
        $this->postJson('/school/cierres/general', $this->datos)->assertRedirect();
        $versiones = DB::table('operaciones_calificaciones')->where('accion', 'cierre')->orderBy('id')->pluck('datos');
        $this->assertCount(2, $versiones);
        $this->assertEquals([7, 8], $versiones->map(fn ($datos) => json_decode($datos)->filas[0]->resultado->promedio)->all());
    }

    public function test_planilla_atomica_y_edicion_con_control_de_version(): void
    {
        $primera = $this->evaluacion('Uno');
        $segunda = $this->evaluacion('Dos');
        $uno = $this->nota($primera, '0') + ['observaciones' => 'Revisar'];
        $dos = $this->nota($segunda, '8,25');
        foreach (['', '11', '1.123'] as $valor) {
            $this->guardar([$uno, $this->nota($segunda, $valor)])->assertStatus(422)->assertJsonValidationErrors('notas.1.valor');
        }
        $this->guardar([$uno, $uno])->assertStatus(422);
        $this->assertDatabaseMissing('grades', ['evaluacion_id' => $primera]);
        $this->guardar([$uno, $dos])->assertOk()->assertJsonPath("versiones.{$this->alumno}-$primera", 1);
        $this->assertDatabaseHas('grades', ['evaluacion_id' => $segunda, 'grade_value' => 8.25]);
        $this->guardar([$this->nota($primera, '4', 1), $dos])->assertStatus(409);
        $this->assertDatabaseHas('grades', ['evaluacion_id' => $primera, 'grade_value' => 0, 'version' => 1]);
        $this->guardar([$this->nota($primera, '9', 1)])->assertOk();
        $this->guardar([$this->nota($primera, '3', 1)])->assertStatus(409);
        $this->assertDatabaseHas('grades', ['evaluacion_id' => $primera, 'grade_value' => 9, 'observations' => 'Revisar', 'version' => 2]);
        $this->assertSame(1, DB::table('grades')->where('evaluacion_id', $primera)->count());
        $this->get('/docente/calificaciones?'.http_build_query($this->datos))->assertOk()->assertSee('Matemática');
    }

    public function test_concepto_individual_sin_equivalencia(): void
    {
        $this->esquema->update(['use_letter_range' => true, 'min_grade' => null, 'max_grade' => null]);
        $this->esquema->detalles()->create(['valor' => 'B', 'label' => 'Bien', 'status' => 'activo']);
        $id = $this->evaluacion('Conceptual');
        $this->guardar([$this->nota($id, '8')])->assertStatus(422);
        $this->guardar([$this->nota($id, 'B')])->assertOk();
        $this->assertDatabaseHas('grades', ['evaluacion_id' => $id, 'concepto' => 'B', 'grade_value' => null]);
    }

    public function test_previsualizacion_sin_persistencia(): void
    {
        $this->esquema->update(['passing_grade' => 7, 'ponderaciones' => [
            ['nombre' => 'Trabajo', 'porcentaje' => 40], ['nombre' => 'Examen', 'porcentaje' => 60],
        ]]);
        $a = $this->evaluacion('Uno');
        $b = $this->evaluacion('Dos', 'Examen');
        $this->guardar([$this->nota($a, '8')])->assertOk();
        $notas = [$this->nota($a, '7', 1), $this->nota($b, '9')];
        $vista = fn ($filas) => $this->postJson('/docente/calificaciones/previsualizar', $this->datos + ['notas' => $filas]);
        $ruta = "resultados.{$this->alumno}";
        $previa = $vista($notas)->assertOk()->assertJsonPath("$ruta.criterios.0.aporte", 2.8)
            ->assertJsonPath("$ruta.situacion", 'aprobado');
        $this->assertArrayNotHasKey('versiones', $previa->json());
        $vista([$this->nota($a, '8')])->assertStatus(409);
        $vista([$this->nota($b, null) + ['estado' => 'no_evaluable']])->assertStatus(422);
        $vista([array_replace($notas[0], ['alumno' => $this->alumno + 1])])->assertForbidden();
        $this->assertDatabaseHas('grades', ['evaluacion_id' => $a, 'grade_value' => 8, 'version' => 1]);
        $this->assertDatabaseMissing('grades', ['evaluacion_id' => $b]);
        $this->assertSame($previa->json('resultados'), $this->guardar($notas)->assertOk()->json('resultados'));
    }

    public function test_promedio_simple_y_estados(): void
    {
        $this->esquema->update(['modalidad' => 'simple', 'ponderaciones' => null, 'passing_grade' => 6]);
        $a = $this->evaluacion('Uno', null);
        $b = $this->evaluacion('Dos', null);
        $ruta = "resultados.{$this->alumno}";
        $this->guardar([$this->nota($a, '0')])->assertOk()
            ->assertJsonPath("$ruta.promedio", '0.00')->assertJsonPath("$ruta.situacion", 'pendiente');
        $this->guardar([$this->nota($b, '5.01')])->assertOk()
            ->assertJsonPath("$ruta.promedio", '2.51')->assertJsonPath("$ruta.situacion", 'no_aprobado');
        $this->guardar([$this->nota($b, null, 1) + ['estado' => 'no_evaluable']])->assertStatus(422);
        foreach (['ausente', 'no_evaluable', 'pendiente'] as $indice => $estado) {
            $datos = ['estado' => $estado, 'observaciones' => 'Justificación'];
            $this->guardar([$this->nota($a, null, $indice + 1) + $datos, $this->nota($b, null, $indice + 1) + $datos])
                ->assertOk()->assertJsonPath("$ruta.situacion", $estado)->assertJsonPath("$ruta.promedio", null);
        }
    }

    public function test_ponderacion_y_esquema_fijado(): void
    {
        $this->esquema->update(['passing_grade' => 6, 'decimales' => 1, 'redondeo' => 'truncar',
            'ponderaciones' => [['nombre' => 'Trabajo', 'porcentaje' => 40], ['nombre' => 'Examen', 'porcentaje' => 60]]]);
        $a = $this->evaluacion('Uno');
        $this->esquema->update(['passing_grade' => 9, 'decimales' => 0, 'redondeo' => 'arriba', 'ponderaciones' => null]);
        $b = $this->evaluacion('Dos');
        $c = $this->evaluacion('Tres', 'Examen');
        $ruta = "resultados.{$this->alumno}";
        $this->guardar([$this->nota($a, '10')])->assertOk()->assertJsonPath("$ruta.promedio", null);
        $this->guardar([$this->nota($c, '7.12')])->assertOk()
            ->assertJsonPath("$ruta.promedio", '8.2')->assertJsonPath("$ruta.situacion", 'pendiente');
        $this->guardar([$this->nota($b, '0')])->assertOk()
            ->assertJsonPath("$ruta.promedio", '6.2')->assertJsonPath("$ruta.situacion", 'aprobado');
    }

    public static function reglasHistoricas(): array
    {
        return [[null], [false]];
    }

    /** @dataProvider reglasHistoricas */
    public function test_regularizacion_historica_con_auditoria(?bool $previa): void
    {
        $this->esquema->update(['use_letter_range' => true, 'min_grade' => null, 'max_grade' => null]);
        foreach (['L' => 'Logro destacado', 'P' => 'En proceso'] as $valor => $label) {
            $this->esquema->detalles()->create(['valor' => $valor, 'label' => $label, 'status' => 'activo', 'aprueba' => $valor === 'P' ? $previa : null]);
        }
        $a = $this->evaluacion('Uno');
        $evaluacion = \App\Models\Evaluacion::findOrFail($a);
        $antes = $evaluacion->escala;
        unset($antes['conceptos'][0]['aprueba']);
        $evaluacion->escala = $antes;
        $evaluacion->save();
        $ruta = "resultados.{$this->alumno}";
        $revision = $this->guardar([$this->nota($a, 'L')])->assertOk()->json("$ruta.revision");
        $this->postJson('/docente/calificaciones', $this->datos + [
            'resultado' => ['alumno' => $this->alumno, 'concepto' => 'L', 'revision' => $revision],
        ])->assertOk()->assertJsonPath("$ruta.situacion", 'pendiente');
        $url = route('school.grading_schemes.regularizar', $a);
        $datos = $this->camposContexto() + ['motivo' => 'QA', 'conceptos' => [1, 0]];
        $this->postJson($url, $datos)->assertForbidden();
        app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(0);
        $colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->withSession($this->contexto($colegio));
        $datos['context_role_id'] = $colegio->id;
        $this->get('/school/grading_schemes')->assertOk()->assertSee('Logro destacado');
        if ($previa !== null) {
            $datos['conceptos'][1] = 1;
            $this->postJson($url, $datos)->assertStatus(422);
            unset($datos['conceptos'][1]);
        }
        $this->postJson($url, $datos)->assertRedirect();
        $this->postJson($url, $datos)->assertStatus(409);
        $this->assertDatabaseHas('regularizaciones_escalas', ['motivo' => 'QA', 'user_id' => $this->usuario->id]);
        $auditoria = DB::table('regularizaciones_escalas')
            ->where('subject_academic_course_id', $evaluacion->subject_academic_course_id)
            ->where('academic_period_id', $evaluacion->academic_period_id)->get();
        $this->assertCount(1, $auditoria);
        $this->assertSame($antes, json_decode($auditoria->first()->antes, true));
        $this->assertSame($evaluacion->fresh()->escala, json_decode($auditoria->first()->despues, true));
        $this->assertSame([true, $previa === null ? false : $antes['conceptos'][1]['aprueba']],
            array_column($evaluacion->fresh()->escala['conceptos'], 'aprueba'));
        $this->withSession($this->contexto());
        foreach (['L' => 'aprobado', 'P' => 'no_aprobado'] as $concepto => $situacion) {
            $this->postJson('/docente/calificaciones', $this->datos + [
                'resultado' => ['alumno' => $this->alumno, 'concepto' => $concepto, 'revision' => $revision],
            ])->assertOk()->assertJsonPath("$ruta.situacion", $situacion);
        }
    }

    public function test_determinacion_conceptual_y_revision(): void
    {
        $this->esquema->update(['use_letter_range' => true, 'min_grade' => null, 'max_grade' => null]);
        $this->esquema->detalles()->create(['valor' => 'B', 'label' => 'Bien', 'status' => 'activo', 'aprueba' => true]);
        $a = $this->evaluacion('Uno');
        $ruta = "resultados.{$this->alumno}";
        $revision = $this->guardar([$this->nota($a, 'B')])->assertOk()
            ->assertJsonPath("$ruta.promedio", null)->assertJsonPath("$ruta.situacion", 'pendiente')->json("$ruta.revision");
        $datos = $this->datos + ['resultado' => ['alumno' => $this->alumno, 'concepto' => 'B', 'revision' => $revision]];
        $this->postJson('/docente/calificaciones', $datos)->assertOk()->assertJsonPath("$ruta.situacion", 'aprobado');
        $this->postJson('/docente/calificaciones/previsualizar', $this->datos + ['notas' => [$this->nota($a, 'B', 1)]])
            ->assertOk()->assertJsonPath("$ruta.situacion", 'pendiente')->assertJsonPath("$ruta.concepto", null);
        $this->postJson('/docente/calificaciones', $datos)->assertOk()->assertJsonPath("$ruta.situacion", 'aprobado');
        $this->guardar([$this->nota($a, 'B', 1)])->assertOk()->assertJsonPath("$ruta.situacion", 'pendiente');
        $this->postJson('/docente/calificaciones', $datos)->assertStatus(409);
        DB::table('academic_periods')->where('id', $this->datos['periodo'])->update([
            'politica' => 'estricta', 'limite_carga' => today()->subDay()->toDateString(),
        ]);
        $this->postJson('/docente/calificaciones', $datos)->assertStatus(422);
    }

    public function test_aislamiento_y_conservacion_de_notas_historicas(): void
    {
        DB::table('grades')->insert([
            'student_id' => $this->alumno, 'academic_period_id' => $this->datos['periodo'],
            'academic_year_course_materia_id' => $this->datos['materia_ciclo'], 'grade_value' => 5, 'observations' => 'Histórica',
        ]);
        $this->guardar([$this->nota($this->evaluacion('Uno'), '8')])->assertOk();
        $this->assertDatabaseHas('grades', ['student_id' => $this->alumno, 'evaluacion_id' => null, 'grade_value' => 5]);
        $exportar = '/docente/calificaciones/exportar?'.http_build_query($this->datos + ['formato'=>'xlsx']);
        $archivo = $this->get($exportar)->assertOk()->streamedContent();
        $otra = $this->segundaInstitucion();
        $rol = $this->asignarRol('Docente', $otra);
        $this->datos['context_school_id'] = $otra->school_id;
        $this->datos['context_role_id'] = $rol->id;
        $this->withSession($this->contexto($rol, $otra))
            ->get('/docente/calificaciones?'.http_build_query($this->datos))->assertNotFound();
        $this->get('/docente/calificaciones/exportar?'.http_build_query($this->datos + ['formato'=>'xlsx']))->assertNotFound();
        $this->importar($archivo, 'xlsx')->assertNotFound();
    }


    public function test_restricciones_de_matricula_asignacion_y_rol(): void
    {
        $exportar = '/docente/calificaciones/exportar?'.http_build_query($this->datos + ['formato'=>'csv']);
        $nota = $this->nota($this->evaluacion('Uno'), '7');
        $this->guardar([array_replace($nota, ['alumno' => $this->alumno + 1])])->assertForbidden();
        DB::table('subject_teacher')->where('subject_courses_id', DB::table('subject_academic_courses')
            ->where('id', $this->datos['materia_ciclo'])->value('materia_id'))->update(['finalizada_at' => now()]);
        $this->guardar([$nota])->assertNotFound();
        $this->get('/docente/calificaciones/exportar?'.http_build_query($this->datos + ['formato'=>'xlsx']))->assertNotFound();
        $rol = $this->asignarRol('Padre', $this->membresia);
        $this->withSession($this->contexto($rol))->get('/docente/calificaciones')->assertForbidden();
        $this->get('/docente/calificaciones/exportar')->assertForbidden();
    }

    public function test_anual_recuperacion_y_cierre(): void
    {
        $this->esquema->update(['passing_grade'=>6,'decimales'=>1,'redondeo'=>'truncar']);
        $id = $this->evaluacion('Trabajo');
        $this->guardar([$this->nota($id, '4')])->assertOk();
        $this->postJson('/docente/calificaciones/cierre', $this->datos + ['huella'=>$this->revision()])->assertRedirect();
        $consultaExportacion = http_build_query($this->datos + ['formato'=>'csv']);
        $this->assertStringContainsString('Provisional', $this->get('/docente/anuales/exportar?'.$consultaExportacion)->assertOk()->streamedContent());
        $cerrado = $this->get('/docente/calificaciones/exportar?'.$consultaExportacion)->assertOk()->streamedContent();
        $this->assertStringContainsString('Cerrado', $cerrado);
        $this->importar($cerrado, 'csv')->assertStatus(422);
        $url = '/docente/anuales';
        $consulta = function () use (&$url) {
            $respuesta = $this->get($url.'?'.http_build_query($this->datos))->assertOk();
            return $this->datos + ['huella'=>$respuesta->viewData('detalle')['huella']];
        };
        $datos = $consulta();
        $intento = ['clave'=>'e'.$id, 'fecha'=>today()->toDateString()];
        $this->postJson($url.'/recuperar', $datos + ['filas'=>[$this->alumno=>$intento + ['pendiente'=>1]]])->assertRedirect();
        $this->postJson($url.'/cierre', $datos + ['confirmar'=>1])->assertStatus(409);
        $this->postJson($url.'/cierre', $consulta() + ['confirmar'=>1])->assertStatus(422);
        $carga = ['filas'=>[$this->alumno=>$intento + ['valor'=>'8']]];
        $this->postJson($url.'/recuperar', $consulta() + $carga)->assertRedirect();
        $this->postJson($url.'/cierre', $consulta() + ['confirmar'=>1])->assertRedirect();
        $this->postJson($url.'/recuperar', $consulta() + $carga)->assertStatus(422);
        $this->cambiarRol($this->asignarRol('Colegio', $this->membresia));
        $url = '/school/anuales';
        $anual = $this->get('/calificaciones?periodo=0&recuperatorios=1')->assertOk()->viewData('filas')->first();
        $this->assertSame('8.00', $anual['nota']);
        $this->postJson('/calificaciones', $this->datos + ['accion' => 'publicacion', 'grupo' => $anual['grupo'], 'ultimo' => 0])->assertRedirect();
        $pdf = '/calificaciones?formato=boletin&grupo='.$anual['grupo'].'&version=1';
        $this->get($pdf)->assertOk();
        $this->postJson('/school/cierres/reapertura', $this->datos + ['motivo' => 'Rectificación'])->assertRedirect();
        $this->get($pdf)->assertOk();
        $vigente = $this->get($url.'?'.http_build_query($this->datos))->assertOk()->viewData('detalle');
        $this->assertTrue($vigente['cerrado']);
        $this->assertEquals(8, $vigente['resumen']['filas'][$this->alumno]['valor']);
        $this->postJson($url.'/reapertura', $consulta() + ['motivo'=>'Corrección'])->assertRedirect();
        $this->postJson($url.'/cierre', $consulta() + ['confirmar' => 1])->assertStatus(422);
        $detalle = $this->get($url.'?'.http_build_query($this->datos))->assertOk()->viewData('detalle');
        $this->assertFalse($detalle['cerrado']);
        $this->assertEquals(8, $detalle['historial']->firstWhere('accion','cierre_anual')->datos['filas'][$this->alumno]['valor']);
    }

    public function test_anual_criterios_y_ponderacion(): void
    {
        $calculo = app(\App\Services\CalculoAnualService::class);
        $escala = ['conceptos' => [], 'aprobacion' => 6, 'decimales' => 1, 'redondeo' => 'convencional'];
        foreach (['mayor' => 8, 'ultima' => 4, 'promedio' => 6, 'minima' => 8] as $criterio => $esperado) {
            $this->assertEquals($esperado, $calculo->recuperar(8, 4, $escala, $criterio));
        }
        $this->assertEquals(6, $calculo->recuperar(4, 9, $escala, 'minima'));
        $this->assertEquals(9, $calculo->recuperar(null, 9, $escala, 'promedio'));
        $periodos = [['valor' => 4, 'aprueba' => false], ['valor' => 8, 'aprueba' => true]];
        $reglas = $escala + ['metodo' => 'ponderado', 'pesos' => [1, 3], 'integradora' => true, 'porcentaje' => 20, 'exigencia' => 'ambos'];
        $resultado = $calculo->anual($periodos, $reglas, $escala, 9, null);
        $this->assertEquals(7.4, $resultado['valor']);
        $this->assertSame('no_aprobado', $resultado['situacion']);
        $this->assertSame('pendiente', $calculo->anual($periodos, $reglas, $escala, null, null)['situacion']);
    }

    public function test_anual_conceptual_y_periodo_abierto(): void
    {
        $this->esquema->update(['use_letter_range' => true, 'min_grade' => null, 'max_grade' => null]);
        $this->esquema->detalles()->create(['valor' => 'B', 'label' => 'Bien', 'status' => 'activo', 'aprueba' => true]);
        $id = $this->evaluacion('Trabajo');
        $revision = $this->guardar([$this->nota($id, 'B')])->assertOk()->json("resultados.{$this->alumno}.revision");
        $this->postJson('/docente/calificaciones', $this->datos + [
            'resultado' => ['alumno' => $this->alumno, 'concepto' => 'B', 'revision' => $revision],
        ])->assertOk();
        $consultaExportacion = http_build_query($this->datos + ['formato'=>'csv']);
        $this->assertStringContainsString('Provisional', $this->get('/docente/anuales/exportar?'.$consultaExportacion)->assertOk()->streamedContent());
        $url = '/docente/anuales';
        $consulta = function () use ($url) {
            return $this->get($url.'?'.http_build_query($this->datos))->assertOk()->viewData('detalle');
        };
        $this->assertNotEmpty($consulta()['resumen']['errores']);
        $this->postJson('/docente/calificaciones/cierre', $this->datos + ['huella' => $this->revision()])->assertRedirect();
        $this->assertSame('pendiente', $consulta()['resumen']['filas'][$this->alumno]['situacion']);
        $this->postJson($url.'/determinar', $this->datos + [
            'huella' => $consulta()['huella'], 'filas' => [$this->alumno => ['concepto' => 'B']],
        ])->assertRedirect();
        $this->assertSame('aprobado', $consulta()['resumen']['filas'][$this->alumno]['situacion']);
        $this->get('/calificaciones?periodo=0')->assertOk()->assertSee('Bien');
        $this->get('/calificaciones?formato=pdf&periodo=0')->assertOk();
    }

    public function test_anual_configuracion_y_recuperatorios_de_periodo_e_integradora(): void
    {
        $this->esquema->update(['passing_grade' => 6, 'decimales' => 1, 'redondeo' => 'truncar']);
        $id = $this->evaluacion('Trabajo');
        $this->guardar([$this->nota($id, '4')])->assertOk();
        $this->postJson('/docente/calificaciones/cierre', $this->datos + ['huella' => $this->revision()])->assertRedirect();
        $this->cambiarRol($this->asignarRol('Colegio', $this->membresia));
        $url = '/school/anuales';
        $consulta = function () use ($url) {
            return $this->get($url.'?'.http_build_query($this->datos))->assertOk()->viewData('detalle');
        };
        $reglas = $consulta()['resumen']['reglas'];
        $reglas['integradora'] = 1;
        $reglas['criterio'] = 'ultima';
        $reglas['inicio'] = today()->toDateString();
        $this->postJson($url.'/configurar', $this->datos + $reglas)->assertRedirect();
        $intento = ['clave' => 'p'.$this->datos['periodo'], 'valor' => '8'];
        $cargar = function ($entrada) use ($url, $consulta) {
            return $this->postJson($url.'/recuperar', $this->datos + [
                'huella' => $consulta()['huella'], 'filas' => [$this->alumno => $entrada + ['fecha' => today()->toDateString()]],
            ]);
        };
        $cargar($intento + ['fecha' => today()->subDay()->toDateString()])->assertStatus(422);
        $cargar($intento)->assertRedirect();
        $cargar($intento)->assertStatus(422);
        $this->postJson($url.'/determinar', $this->datos + [
            'huella' => $consulta()['huella'], 'filas' => [$this->alumno => ['integradora' => '4']],
        ])->assertRedirect();
        $cargar(['clave' => 'integradora', 'valor' => '9'])->assertRedirect();
        $this->assertEquals(8.2, $consulta()['resumen']['filas'][$this->alumno]['valor']);
    }
}

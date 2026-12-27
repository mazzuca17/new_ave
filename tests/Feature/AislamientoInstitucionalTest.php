<?php

namespace Tests\Feature;

use App\Models\AcademicYearCourses;
use App\Models\AcademicYearCourseMateria;
use App\Models\AcademicYearCourseStudent;
use App\Models\Cursos;
use App\Models\Emails;
use App\Models\EmailsAttachments;
use App\Models\EmailsRecipient;
use App\Models\Eventos;
use App\Models\Forum;
use App\Models\ForumMessage;
use App\Models\Materias;
use App\Models\MateriasHorarios;
use App\Models\Profesors;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\Students;
use App\Models\User;
use App\Services\InstitutionContextService;
use App\Services\InstitutionRoleService;
use App\Notifications\AnnouncementNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\InstitutionTestCase;

class AislamientoInstitucionalTest extends InstitutionTestCase
{
    private $otra;
    private $colegio;
    private $colegioB;
    private $cursoA;
    private $cursoB;
    private $materiaA;
    private $materiaB;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->colegio = $this->asignarRol('Colegio', $this->membresia);
        $this->otra = $this->segundaInstitucion();
        $this->colegioB = $this->asignarRol('Colegio', $this->otra);
        $this->cursoA = $this->crearCursoCiclo($this->escuela->id);
        $this->cursoB = $this->crearCursoCiclo($this->otra->school_id);
        $this->materiaA = $this->materia($this->cursoA, 'Materia-A-privada');
        $this->materiaB = $this->materia($this->cursoB, 'Materia-B-privada');
        $this->actingAs($this->usuario)->withSession($this->contexto($this->colegioB, $this->otra));
    }

    private function materia(AcademicYearCourses $curso, string $nombre): Materias
    {
        $materia = Materias::create(['school_id' => $curso->Cursos->school_id, 'curso_id' => $curso->course_id,
            'code_materia' => 'QA-AVE012', 'nombre' => $nombre]);
        AcademicYearCourseMateria::create(['academic_year_course_id' => $curso->id, 'materia_id' => $materia->id]);
        return $materia;
    }

    private function perfil(string $tipo, int $institucion)
    {
        $usuario = User::create(['name' => uniqid('Persona-AVE012-'), 'email' => uniqid('ave012-').'@example.test',
            'password' => bcrypt('prueba'), 'numero_documento' => uniqid('AVE012-'), 'tipo_documento' => 'otro', 'pais_documento' => 'AR']);
        $membresia = SchoolUser::create(['user_id' => $usuario->id, 'school_id' => $institucion, 'status' => 'activa']);
        SchoolUserPeriod::crearVigencia($membresia, ['starts_at' => now()->subDay()]);
        Role::firstOrCreate(['name' => $tipo, 'team_id' => $institucion, 'guard_name' => 'web']);
        app(InstitutionRoleService::class)->asignar($usuario, $membresia, $tipo);
        $clase = $tipo === 'Docente' ? Profesors::class : Students::class;
        return $clase::create(['school_user_id' => $membresia->id, 'user_id' => $usuario->id, 'school_id' => $institucion]);
    }

    private function entrar(User $usuario, int $institucion, string $rol): void
    {
        $contexto = app(InstitutionContextService::class)->contextosValidos($usuario)
            ->first(function ($contexto) use ($institucion, $rol) { return $contexto['school_id'] === $institucion && $contexto['role']->name === $rol; });
        $this->assertNotNull($contexto);
        $this->actingAs($usuario)->withSession(['institution_context' => ['school_id' => $institucion,
            'role_id' => $contexto['role_id'], 'role_period_id' => $contexto['role_period_id'],
            'institution_version' => $contexto['institution_version'], 'token' => str_repeat('a', 64)]]);
    }

    private function evento(int $institucion, string $titulo): Eventos
    {
        return Eventos::create(['school_id' => $institucion, 'user_id' => $this->usuario->id,
            'title' => $titulo, 'description' => 'Conservar', 'fecha' => '2026-12-20', 'type_event' => 1]);
    }

    private function foro(Materias $materia): Forum
    {
        return Forum::create(['school_id' => $materia->school_id, 'materia_id' => $materia->id,
            'title' => uniqid('Foro-'), 'created_by' => $this->usuario->id, 'is_active' => true]);
    }

    public function test_listados_y_dashboard_operan_en_la_institucion_alternativa(): void
    {
        $this->getJson(route('school.materias.data'))->assertOk()->assertSee($this->materiaB->nombre)->assertDontSee($this->materiaA->nombre);
        $this->getJson(route('school.courses.data'))->assertOk()->assertSee($this->cursoB->Cursos->name)->assertDontSee($this->cursoA->Cursos->name);
        $this->getJson(route('school.ciclos.data'))->assertOk()->assertSee($this->cursoB->AcademicYear->name)->assertDontSee($this->cursoA->AcademicYear->name);
        $this->getJson(route('school.courses.orientation.data'))->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->get(route('school.dashboard'))->assertOk()->assertSee($this->cursoB->Cursos->name)->assertDontSee($this->cursoA->Cursos->name);
        $this->get(route('school.materias.details', $this->materiaB->id))->assertOk();
        $this->get(route('school.courses.dashboard', $this->cursoB->course_id))->assertOk();
        $this->get(route('school.courses.list_materias', $this->cursoB->course_id))->assertOk();
        $this->get(route('school.courses.list_students', $this->cursoB->course_id))->assertOk();
    }

    public function test_datatables_alumnos_por_curso_califica_columnas_al_ordenar(): void
    {
        $alumnoA = $this->perfil('Alumno', $this->escuela->id);
        $alumnoB = $this->perfil('Alumno', $this->otra->school_id);
        AcademicYearCourseStudent::create(['student_id' => $alumnoA->id, 'academic_year_course_id' => $this->cursoA->id, 'status' => 'cursando']);
        AcademicYearCourseStudent::create(['student_id' => $alumnoB->id, 'academic_year_course_id' => $this->cursoB->id, 'status' => 'cursando']);
        $parametros = ['curso_id' => $this->cursoB->course_id, 'draw' => 1, 'start' => 0, 'length' => 10,
            'columns' => [['data' => 'last_name', 'name' => 'user.last_name', 'searchable' => 'true', 'orderable' => 'true']],
            'order' => [['column' => 0, 'dir' => 'asc']]];
        $this->getJson(route('school.alumnos.data', $parametros))->assertOk()->assertJsonMissing(['error' => 'No se pudo cargar el listado de alumnos.'])->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.id', $alumnoB->id);
        $this->getJson(route('school.alumnos.data', ['curso_id' => $this->cursoA->course_id]))->assertNotFound();
    }

    public function test_login_alumno_y_cuenta_sin_membresia_tienen_destinos_autorizados(): void
    {
        $alumno = $this->perfil('Alumno', $this->otra->school_id);
        auth()->logout();
        $this->flushSession();
        $this->post(route('login'), ['email' => $alumno->user->email, 'password' => 'prueba'])->assertRedirect(route('forums.index'));
        $this->get(route('forums.index'))->assertOk();
        $this->get(route('school.dashboard'))->assertForbidden();
        auth()->logout();
        $this->flushSession();
        $padre = User::create(['name' => 'Responsable QA', 'email' => uniqid('padre-').'@example.test', 'password' => bcrypt('prueba')]);
        $this->post(route('login'), ['email' => $padre->email, 'password' => 'prueba'])->assertRedirect(route('responsabilidades.index'));
        $this->get(route('responsabilidades.index'))->assertOk();
        $this->get(route('school.dashboard'))->assertForbidden();
    }

    public function test_colegio_consulta_foros_y_no_puede_crearlos(): void
    {
        $foro = $this->foro($this->materiaB);
        $this->get(route('school.materias.details', $this->materiaB->id))->assertOk()->assertSee($foro->title)->assertDontSee('Crear foro');
        $this->get(route('forums.create'))->assertForbidden();
        $this->postJson(route('forums.store'), ['materia_id' => $this->materiaB->id, 'title' => 'No crear', 'context_token' => str_repeat('a', 64)])->assertForbidden();
        $this->patchJson(route('forums.toggle_status', $foro->id), ['context_token' => str_repeat('a', 64)])->assertRedirect();
    }

    public function test_perfiles_y_busquedas_no_exponen_la_otra_institucion(): void
    {
        $alumnoA = $this->perfil('Alumno', $this->escuela->id);
        $alumnoB = $this->perfil('Alumno', $this->otra->school_id);
        $docenteA = $this->perfil('Docente', $this->escuela->id);
        $docenteB = $this->perfil('Docente', $this->otra->school_id);
        $this->getJson(route('school.alumnos.data'))->assertOk()->assertSee($alumnoB->user->name)->assertDontSee($alumnoA->user->name);
        $this->getJson(route('school.docentes.data'))->assertOk()->assertSee($docenteB->user->name)->assertDontSee($docenteA->user->name);
        $this->get(route('school.alumnos.profile', $alumnoA->id))->assertNotFound();
        $this->get(route('school.docentes.edit', $docenteA->id))->assertNotFound();
        $this->postJson(route('school.alumnos.save_edit'), ['student_id' => $alumnoA->id, 'context_token' => str_repeat('a', 64), 'alergias' => 'No guardar'])->assertNotFound();
        $this->assertNull($alumnoA->fresh()->alergias);
    }

    public function test_cursos_y_orientaciones_rechazan_ids_ajenos_sin_escrituras(): void
    {
        $antes = Cursos::count();
        $this->postJson(route('school.courses.create'), ['curso' => 'No guardar', 'nivel' => 'Secundaria',
            'orientacion_id' => $this->cursoA->Cursos->orientation, 'context_token' => str_repeat('a', 64)])->assertUnprocessable();
        $this->assertSame($antes, Cursos::count());
        $this->get(route('school.courses.edit', $this->cursoA->course_id))->assertNotFound();
        $this->postJson(route('school.courses.save_edit'), ['course_id' => $this->cursoA->course_id, 'curso' => 'No guardar',
            'context_token' => str_repeat('a', 64)])->assertNotFound();
        $this->get(route('school.courses.orientation.edit', $this->cursoA->Cursos->orientation))->assertNotFound();
        $this->assertNotEquals('No guardar', $this->cursoA->Cursos->fresh()->name);
    }

    public function test_alta_curso_no_toma_un_ciclo_activo_de_otra_institucion(): void
    {
        $this->cursoA->AcademicYear->update(['status' => 1]);
        $this->cursoB->AcademicYear->update(['status' => 0]);
        $this->post(route('school.courses.create'), ['curso' => 'Curso-B-sin-ciclo', 'nivel' => 'Secundaria',
            'orientacion_id' => $this->cursoB->Cursos->orientation, 'context_token' => str_repeat('a', 64)])->assertRedirect();
        $curso = Cursos::where('name', 'Curso-B-sin-ciclo')->sole();
        $this->assertSame($this->otra->school_id, $curso->school_id);
        $this->assertCount(0, $curso->academicYearCourses);
    }

    public function test_eventos_y_calendario_rechazan_cruces_y_conservan_eventos_previos(): void
    {
        $eventoA = $this->evento($this->escuela->id, 'Evento-A-privado');
        $eventoB = $this->evento($this->otra->school_id, 'Evento-B-privado');
        $this->get(route('school.events.view'))->assertOk()->assertSee($eventoB->title)->assertDontSee($eventoA->title);
        $this->getJson('/school/api/eventos/'.$eventoA->id)->assertNotFound();
        $this->getJson('/school/api/materias?curso_id='.$this->cursoA->course_id)->assertNotFound();
        $this->postJson(route('school.events.update'), ['event_id' => $eventoA->id, 'title' => 'No guardar',
            'description' => 'No guardar', 'fecha' => '2026-12-21', 'context_token' => str_repeat('a', 64)])->assertNotFound();
        $this->deleteJson(route('school.events.delete_by_id', $eventoA->id), ['context_token' => str_repeat('a', 64)])->assertNotFound();
        $this->putJson(route('school.events.update_by_id', $eventoB->id), ['title' => 'No guardar', 'date' => '2026-12-21',
            'id_curso' => $this->cursoB->course_id, 'id_materia' => $this->materiaA->id, 'context_token' => str_repeat('a', 64)])->assertUnprocessable();
        $this->assertSame('Evento-B-privado', $eventoB->fresh()->title);
        $this->assertNotNull($eventoA->fresh());
        $this->putJson(route('school.events.update_by_id', $eventoB->id), ['title' => 'Evento-B-editado', 'date' => '2026-12-21',
            'id_curso' => $this->cursoB->course_id, 'id_materia' => $this->materiaB->id, 'context_token' => str_repeat('a', 64)])->assertOk();
        $this->assertSame($this->materiaB->id, $eventoB->fresh()->materia_id);
    }

    public function test_foros_requieren_asignacion_docente_y_no_solo_pertenencia(): void
    {
        $docente = $this->perfil('Docente', $this->otra->school_id);
        $otraMateria = $this->materia($this->cursoB, 'Materia-no-asignada');
        DB::table('subject_teacher')->insert(['teacher_id' => $docente->id, 'subject_courses_id' => $this->materiaB->id]);
        $propio = $this->foro($this->materiaB);
        $ajeno = $this->foro($otraMateria);
        $this->entrar($docente->user, $this->otra->school_id, 'Docente');
        $this->get(route('forums.show', $propio->id))->assertOk();
        $this->get(route('forums.edit', $ajeno->id))->assertForbidden();
        $this->postJson(route('forums.store'), ['materia_id' => $otraMateria->id, 'title' => 'No crear', 'context_token' => str_repeat('a', 64)])->assertUnprocessable();
        $this->patchJson(route('forums.toggle_status', $ajeno->id), ['context_token' => str_repeat('a', 64)])->assertForbidden();
        $this->post(route('forums.messages.store', $propio->id), ['body' => 'Mensaje autorizado', 'context_token' => str_repeat('a', 64)])->assertRedirect();
        $this->assertSame(1, ForumMessage::where('forum_id', $propio->id)->count());
        $this->get(route('forums.show', $propio->id))->assertOk()->assertSee('Mensaje autorizado')->assertSee('Publicar');
        $this->get(route('school.materias.details', $this->materiaB->id))->assertOk()->assertSee($propio->title)->assertSee('Crear foro');
        $this->get(route('school.materias.details', $otraMateria->id))->assertForbidden();
        DB::table('subject_teacher')->where('teacher_id', $docente->id)->update(['finalizada_at' => now()]);
        $this->get(route('forums.show', $propio->id))->assertForbidden();
    }

    public function test_alumno_accede_por_inscripcion_y_comentarios_no_admiten_otro_foro(): void
    {
        $alumno = $this->perfil('Alumno', $this->otra->school_id);
        $inscripcion = AcademicYearCourseStudent::create(['student_id' => $alumno->id, 'academic_year_course_id' => $this->cursoB->id, 'status' => 'cursando']);
        $propio = $this->foro($this->materiaB);
        $ajeno = $this->foro($this->materiaA);
        $mensaje = ForumMessage::create(['forum_id' => $ajeno->id, 'user_id' => $this->usuario->id, 'body' => 'No acceder']);
        $this->entrar($alumno->user, $this->otra->school_id, 'Alumno');
        $this->get(route('forums.show', $propio->id))->assertOk();
        $this->get(route('forums.show', $ajeno->id))->assertNotFound();
        $this->postJson(route('forums.comments.store', [$propio->id, $mensaje->id]), ['body' => 'No guardar', 'context_token' => str_repeat('a', 64)])->assertNotFound();
        $inscripcion->update(['status' => 'retirado']);
        $this->get(route('forums.show', $propio->id))->assertForbidden();
    }

    public function test_relaciones_docentes_recuperan_horarios_y_ciclos_sin_confundir_ids(): void
    {
        $docente = $this->perfil('Docente', $this->otra->school_id);
        foreach ([$this->materiaA, $this->materiaB] as $materia) {
            DB::table('subject_teacher')->insert(['teacher_id' => $docente->id, 'subject_courses_id' => $materia->id]);
            MateriasHorarios::create(['subject_course_id' => $materia->id, 'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '09:00']);
        }
        $duplicada = $this->materia($this->cursoB, 'Otra materia del mismo ciclo');
        DB::table('subject_teacher')->insert(['teacher_id' => $docente->id, 'subject_courses_id' => $duplicada->id]);
        $this->assertCount(1, $docente->horarios);
        $this->assertSame([$this->cursoB->academic_year_id], $docente->ciclosLectivos->modelKeys());
        $cargado = Profesors::with('horarios', 'ciclosLectivos')->findOrFail($docente->id);
        $this->assertCount(1, $cargado->horarios);
        $this->assertSame([$this->cursoB->academic_year_id], $cargado->ciclosLectivos->modelKeys());
    }

    public function test_mensajeria_restringe_destinatarios_y_operaciones_a_participantes(): void
    {
        $destino = $this->perfil('Alumno', $this->otra->school_id);
        $ajeno = $this->perfil('Alumno', $this->escuela->id);
        $antes = Emails::count();
        $this->postJson(route('mensajes.send'), ['to' => (string) $ajeno->user_id, 'subject' => 'No crear', 'message' => 'Privado',
            'context_token' => str_repeat('a', 64)])->assertUnprocessable();
        $this->assertSame($antes, Emails::count());
        $this->postJson(route('mensajes.send'), ['to' => (string) $destino->user_id, 'subject' => 'Mensaje-B-privado',
            'message' => 'Contenido autorizado', 'context_token' => str_repeat('a', 64)])->assertOk();
        $mensaje = Emails::where('subject', 'Mensaje-B-privado')->sole();
        $this->assertSame($this->otra->school_id, $mensaje->school_id);
        $this->get(route('mensajes.show_sent', $mensaje->id))->assertOk();
        $this->entrar($destino->user, $this->otra->school_id, 'Alumno');
        $this->get(route('mensajes.show', $mensaje->id))->assertOk();
        $this->post(route('mensajes.reply', $mensaje->id), ['body' => 'Respuesta', 'context_token' => str_repeat('a', 64)])->assertRedirect();
        $this->entrar($ajeno->user, $this->escuela->id, 'Alumno');
        $this->get(route('mensajes.show', $mensaje->id))->assertNotFound();
        $this->postJson(route('mensajes.reply', $mensaje->id), ['body' => 'No crear', 'context_token' => str_repeat('a', 64)])->assertNotFound();
    }

    public function test_bandejas_y_notificaciones_separan_dos_instituciones_del_mismo_usuario(): void
    {
        foreach ([[$this->escuela->id, 'Notificacion-A-privada'], [$this->otra->school_id, 'Notificacion-B-privada']] as [$institucion, $asunto]) {
            $mensaje = Emails::create(['school_id' => $institucion, 'sender_id' => $this->usuario->id, 'subject' => $asunto, 'body' => 'Privado']);
            EmailsRecipient::create(['email_id' => $mensaje->id, 'recipient_id' => $this->usuario->id]);
            $avisos[$asunto] = $this->usuario->notifications()->create(['id' => (string) Str::uuid(), 'type' => AnnouncementNotification::class,
                'data' => ['announcement_id' => $mensaje->id, 'subject' => $asunto]]);
        }
        $this->usuario->notifications()->create(['id' => (string) Str::uuid(), 'type' => AnnouncementNotification::class,
            'data' => $avisos['Notificacion-B-privada']->data]);
        $this->get(route('mensajes.index'))->assertOk()->assertSee('Notificacion-B-privada')->assertDontSee('Notificacion-A-privada');
        $this->get(route('mensajes.enviados'))->assertOk()->assertSee('Notificacion-B-privada')->assertDontSee('Notificacion-A-privada');
        $this->get(route('notifications.index'))->assertOk()->assertSee('Notificacion-B-privada')->assertDontSee('Notificacion-A-privada')
            ->assertViewHas('notifications', fn ($lista) => $lista->total() === 1);
        $contexto = ['context_token' => str_repeat('a', 64)];
        $this->post(route('notifications.read', $avisos['Notificacion-A-privada']->id), $contexto)->assertNotFound();
        $this->post(route('notifications.read', $avisos['Notificacion-B-privada']->id), $contexto)->assertRedirect();
        $this->assertSame([$avisos['Notificacion-A-privada']->id], $this->usuario->unreadNotifications()->pluck('id')->all());
    }

    public function test_borrador_privado_se_envia_a_varios_destinatarios_sin_duplicados(): void
    {
        $primero = $this->perfil('Alumno', $this->otra->school_id);
        $segundo = $this->perfil('Alumno', $this->otra->school_id);
        $ajeno = $this->perfil('Alumno', $this->escuela->id);
        $this->get(route('mensajes.create'))->assertOk()
            ->assertSee('buscar-destinatarios')->assertSee('role:Alumno')
            ->assertSee('role="combobox"', false)->assertSee('aria-expanded="false"', false)
            ->assertSee('id="desplegable-destinatarios" class="border rounded bg-white shadow-sm" hidden', false)
            ->assertSee('id="grupo-destinatarios"', false)->assertSee('class="container mensajeria"', false)
            ->assertDontSee('type="checkbox" name="to[]"', false)
            ->assertSee($primero->user->name)->assertDontSee($ajeno->user->name);
        $datos = ['to' => ['role:Alumno', (string) $primero->user_id, (string) $segundo->user_id, (string) $primero->user_id],
            'subject' => 'Borrador privado', 'message' => '<script>alert(1)</script>', 'context_token' => str_repeat('a', 64)];
        $this->postJson(route('mensajes.save_draft'), $datos)->assertOk();
        $mensaje = Emails::where('subject', $datos['subject'])->sole();
        $this->assertTrue($mensaje->is_draft);
        $this->assertCount(2, $mensaje->recipients);
        Notification::assertNothingSent();
        $this->get(route('mensajes.drafts'))->assertOk()->assertSee($datos['subject']);
        $this->get(route('mensajes.edit', $mensaje->id))->assertOk()
            ->assertSee('etiquetas-destinatarios')->assertSee('aria-current="page"', false)
            ->assertSee('name="to[]" value="'.$primero->user_id.'"', false)
            ->assertSee('name="to[]" value="'.$segundo->user_id.'"', false);
        $this->get(route('mensajes.enviados'))->assertOk()->assertDontSee($datos['subject']);
        $this->entrar($primero->user, $this->otra->school_id, 'Alumno');
        $this->get(route('mensajes.show', $mensaje->id))->assertNotFound();
        $this->get(route('mensajes.edit', $mensaje->id))->assertNotFound();
        $this->postJson(route('mensajes.send'), $datos + ['draft_id' => $mensaje->id])->assertUnprocessable();
        $this->entrar($this->usuario, $this->otra->school_id, 'Colegio');
        $this->postJson(route('mensajes.send'), $datos + ['draft_id' => $mensaje->id])->assertOk();
        $this->assertFalse($mensaje->fresh()->is_draft);
        Notification::assertSentTo([$primero->user, $segundo->user], AnnouncementNotification::class);
        $this->entrar($primero->user, $this->otra->school_id, 'Alumno');
        $this->get(route('mensajes.show', $mensaje->id))->assertOk()->assertSee($datos['subject'])->assertDontSee('<script>alert(1)</script>', false);
        $this->assertTrue((bool) $mensaje->recipients()->where('recipient_id', $primero->user_id)->value('is_read'));
        $this->entrar($this->usuario, $this->otra->school_id, 'Colegio');
        $this->get(route('mensajes.show_sent', $mensaje->id))->assertOk()
            ->assertSee('1 de 2 leyeron el mensaje')->assertSee('Sin leer')->assertSee('aria-current="page"', false);
        $this->entrar($primero->user, $this->otra->school_id, 'Alumno');
        $this->patch(route('mensajes.read', $mensaje->id), ['is_read' => '0', 'context_token' => str_repeat('a', 64)])->assertRedirect();
        $this->get(route('mensajes.index', ['read' => '0', 'q' => 'Borrador']))->assertOk()->assertSee($datos['subject']);
        $this->get(route('mensajes.index', ['read' => '1']))->assertOk()->assertDontSee($datos['subject']);
    }

    public function test_reenvio_copia_adjuntos_y_rechaza_original_ajeno(): void
    {
        Storage::fake('local');
        $destino = $this->perfil('Alumno', $this->otra->school_id);
        $mensaje = Emails::create(['school_id' => $this->otra->school_id, 'sender_id' => $this->usuario->id,
            'subject' => 'Original', 'body' => 'Contenido']);
        Storage::disk('local')->put('private/ave012/mensajes/original.txt', 'Adjunto privado');
        $mensaje->attachments()->create(['file_path' => 'private/ave012/mensajes/original.txt', 'file_name' => 'original.txt']);
        $datos = ['to' => [(string) $destino->user_id], 'subject' => 'RV: Original', 'message' => 'Contenido',
            'forward_id' => $mensaje->id, 'context_token' => str_repeat('a', 64)];
        $this->postJson(route('mensajes.send'), $datos)->assertOk();
        $nuevo = Emails::where('subject', 'RV: Original')->sole();
        $adjunto = $nuevo->attachments()->sole();
        $this->assertNotSame('private/ave012/mensajes/original.txt', $adjunto->file_path);
        $this->assertSame('Adjunto privado', Storage::disk('local')->get($adjunto->file_path));
        $this->entrar($this->usuario, $this->escuela->id, 'Colegio');
        $this->get(route('mensajes.forward', $mensaje->id))->assertNotFound();
    }

    public function test_imagenes_inline_de_mensajeria_exigen_participacion_y_mime_real(): void
    {
        Storage::fake('local');
        $destino = $this->perfil('Alumno', $this->otra->school_id);
        $ajeno = $this->perfil('Alumno', $this->otra->school_id);
        $mensaje = Emails::create(['school_id' => $this->otra->school_id, 'sender_id' => $this->usuario->id,
            'subject' => 'Imagen protegida', 'body' => 'Contenido']);
        $mensaje->recipients()->create(['recipient_id' => $destino->user_id]);
        Storage::disk('local')->put('private/ave012/mensajes/imagen.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aOZkAAAAASUVORK5CYII='));
        Storage::disk('local')->put('private/ave012/mensajes/falsa.png', '<html>Contenido</html>');
        $imagen = $mensaje->attachments()->create(['file_path' => 'private/ave012/mensajes/imagen.png', 'file_name' => 'imagen.png', 'mime_type' => 'image/png']);
        $falsa = $mensaje->attachments()->create(['file_path' => 'private/ave012/mensajes/falsa.png', 'file_name' => 'falsa.png', 'mime_type' => 'image/png']);
        $url = route('adjuntos.descargar', ['mensaje', $imagen->id, 'imagen' => 1]);
        $this->entrar($destino->user, $this->otra->school_id, 'Alumno');
        $this->get(route('mensajes.show', $mensaje->id))->assertOk()->assertSee('imagen.png');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('adjuntos.descargar', ['mensaje', $falsa->id, 'imagen' => 1]))->assertDownload('falsa.png');
        $this->entrar($ajeno->user, $this->otra->school_id, 'Alumno');
        $this->get($url)->assertForbidden();
    }

    public function test_busqueda_de_enviados_conserva_filtros_y_paginacion(): void
    {
        for ($numero = 1; $numero <= 12; $numero++) {
            Emails::create(['school_id' => $this->otra->school_id, 'sender_id' => $this->usuario->id,
                'subject' => 'Paginación QA '.$numero, 'body' => 'Texto para buscar']);
        }
        $this->get(route('mensajes.enviados', ['q' => 'Texto para buscar']))->assertOk()
            ->assertSee('Paginación QA 12')->assertDontSee('Paginación QA 1<', false)->assertSee('page=2');
        $this->get(route('mensajes.enviados', ['q' => 'Texto para buscar', 'page' => 2]))->assertOk()
            ->assertSee('Paginación QA 1')->assertDontSee('Paginación QA 12');
    }

    public function test_descargas_exigen_institucion_y_participacion_sin_exponer_ruta_publica(): void
    {
        Storage::fake('local');
        $mensaje = Emails::create(['school_id' => $this->otra->school_id, 'sender_id' => $this->usuario->id, 'subject' => 'Adjunto', 'body' => 'Privado']);
        Storage::disk('local')->put('private/ave012/mensajes/prueba.txt', 'Contenido privado');
        $adjunto = EmailsAttachments::create(['email_id' => $mensaje->id, 'file_path' => 'private/ave012/mensajes/prueba.txt', 'file_name' => 'prueba.txt']);
        $this->get(route('adjuntos.descargar', ['mensaje', $adjunto->id]))->assertOk()->assertDownload('prueba.txt');
        $ajeno = $this->perfil('Alumno', $this->otra->school_id);
        $this->entrar($ajeno->user, $this->otra->school_id, 'Alumno');
        $this->get(route('adjuntos.descargar', ['mensaje', $adjunto->id]))->assertForbidden();
    }

    public function test_suspension_revocacion_y_contexto_vencido_no_producen_cambios_parciales(): void
    {
        $evento = $this->evento($this->otra->school_id, 'Conservar');
        $datos = ['event_id' => $evento->id, 'title' => 'No guardar', 'description' => 'No guardar', 'fecha' => '2026-12-21', 'context_token' => 'vencido'];
        $this->postJson(route('school.events.update'), $datos)->assertStatus(409);
        $datos['context_token'] = str_repeat('a', 64);
        $this->otra->school->update(['estado' => 'suspendida', 'version_institucional' => $this->otra->school->version_institucional + 1]);
        $this->postJson(route('school.events.update'), $datos)->assertStatus(409);
        $this->assertSame('Conservar', $evento->fresh()->title);
        $this->otra->school->update(['estado' => 'activa']);
        $this->entrar($this->usuario, $this->otra->school_id, 'Colegio');
        app(InstitutionRoleService::class)->revocar($this->usuario, $this->otra, $this->colegioB->id);
        $this->postJson(route('school.events.update'), $datos)->assertStatus(409);
        $this->assertSame('Conservar', $evento->fresh()->title);
    }

    public function test_superadmin_no_recibe_acceso_academico_ni_a_comunicaciones(): void
    {
        $rol = Role::firstOrCreate(['name' => 'Superadmin', 'team_id' => 0, 'guard_name' => 'web']);
        setPermissionsTeamId(0);
        $this->usuario->assignRole($rol);
        foreach (['school.alumnos.index', 'school.docentes.index', 'school.events.view', 'forums.index', 'mensajes.index', 'notifications.index'] as $ruta) {
            $this->get(route($ruta))->assertForbidden();
        }
    }

    public function test_altas_de_perfiles_en_institucion_alternativa_preservan_la_identidad_previa(): void
    {
        foreach (['Alumno', 'Docente'] as $rol) {
            Role::firstOrCreate([
                'name' => $rol,
                'team_id' => InstitutionContextService::TEAM_GLOBAL,
                'guard_name' => 'web',
            ]);
        }

        $anterior = $this->usuario->fresh()->getAttributes();
        foreach (['alumnos', 'docentes'] as $modulo) {
            $correo = uniqid('alta-ave012-').'@example.test';
            $this->postJson(route('school.'.$modulo.'.create'), ['name' => 'Alta en B', 'last_name' => 'Prueba', 'email' => $correo,
                'numero_documento' => uniqid('AVE012-'), 'tipo_documento' => 'otro', 'pais_documento' => 'AR',
                'academic_year_course_id' => $this->cursoB->id, 'context_token' => str_repeat('a', 64)])->assertRedirect();
            $persona = User::where('email', $correo)->sole();
            $perfil = $modulo === 'alumnos' ? Students::where('user_id', $persona->id)->sole() : Profesors::where('user_id', $persona->id)->sole();
            $this->assertSame($this->otra->school_id, $perfil->school_id);
            $this->assertSame($this->otra->school_id, $perfil->membership->school_id);
        }
        $this->assertSame([], array_keys(array_diff_assoc($anterior, $this->usuario->fresh()->getAttributes())));
    }

    private function datosMateria(Profesors $docente, array $cambios = []): array
    {
        return array_replace(['name' => uniqid('Materia-AVE012-'), 'curso_id' => $this->cursoB->course_id,
            'academic_year_course_id' => $this->cursoB->id, 'teachers' => [$docente->id],
            'schedules' => [['day' => 'Lunes', 'from' => '08:00', 'to' => '09:00']], 'context_token' => str_repeat('a', 64)], $cambios);
    }

    public function test_materia_valida_se_crea_en_b_y_docente_ajeno_no_deja_escrituras_parciales(): void
    {
        $docente = $this->perfil('Docente', $this->otra->school_id);
        $datos = $this->datosMateria($docente);
        $this->postJson(route('school.materias.store'), $datos)->assertRedirect();
        $materia = Materias::where('nombre', $datos['name'])->sole();
        $this->assertSame($this->otra->school_id, $materia->school_id);
        $ajeno = $this->perfil('Docente', $this->escuela->id);
        $tablas = ['materias', 'subject_teacher', 'subject_schedules', 'subject_academic_courses'];
        $antes = [];
        foreach ($tablas as $tabla) { $antes[$tabla] = DB::table($tabla)->orderBy('id')->get()->toJson(); }
        $this->postJson(route('school.materias.store'), $this->datosMateria($ajeno, [
            'schedules' => [['day' => 'Martes', 'from' => '10:00', 'to' => '11:00']],
        ]))->assertUnprocessable();
        foreach ($tablas as $tabla) { $this->assertSame($antes[$tabla], DB::table($tabla)->orderBy('id')->get()->toJson()); }
    }

    public function test_horarios_rechazan_solapamiento_de_curso_docente_y_de_la_misma_solicitud(): void
    {
        $docente = $this->perfil('Docente', $this->otra->school_id);
        $this->postJson(route('school.materias.store'), $this->datosMateria($docente))->assertRedirect();
        $cantidad = Materias::count();
        $otroCurso = $this->crearCursoCiclo($this->otra->school_id);
        foreach ([$this->datosMateria($docente), $this->datosMateria($docente, [
            'curso_id' => $otroCurso->course_id, 'academic_year_course_id' => $otroCurso->id,
        ]), $this->datosMateria($docente, ['schedules' => [
            ['day' => 'Martes', 'from' => '08:00', 'to' => '10:00'], ['day' => 'Martes', 'from' => '09:00', 'to' => '11:00'],
        ]]), $this->datosMateria($docente, ['schedules' => [['day' => 'No existe', 'from' => '08:00', 'to' => '09:00']]])] as $datos) {
            $this->postJson(route('school.materias.store'), $datos)->assertUnprocessable();
            $this->assertSame($cantidad, Materias::count());
        }
    }

    public function test_referencias_legacy_inconsistentes_no_se_exponen_ni_se_eliminan(): void
    {
        $inconsistente = Materias::create(['school_id' => $this->otra->school_id, 'curso_id' => $this->cursoA->course_id,
            'code_materia' => 'QA', 'nombre' => 'Materia-cruzada-no-exponer']);
        $evento = $this->evento($this->otra->school_id, 'Evento-cruzado-no-exponer');
        $evento->update(['curso_id' => $this->cursoA->course_id]);
        $alumno = $this->perfil('Alumno', $this->otra->school_id);
        $inscripcion = AcademicYearCourseStudent::create(['student_id' => $alumno->id,
            'academic_year_course_id' => $this->cursoA->id, 'status' => 'cursando']);
        $this->getJson(route('school.materias.data'))->assertOk()->assertDontSee($inconsistente->nombre);
        $this->get(route('school.materias.details', $inconsistente->id))->assertNotFound();
        $this->getJson('/school/api/eventos/'.$evento->id)->assertNotFound();
        $this->assertCount(0, $alumno->inscripciones);
        $this->assertDatabaseHas('student_enrollments', ['id' => $inscripcion->id]);
        $this->assertNotNull($evento->fresh());
        $this->assertNotNull($inconsistente->fresh());
    }

    public function test_curso_con_historial_y_alta_ambigua_preservan_los_registros(): void
    {
        $this->deleteJson('/school/courses/delete/'.$this->cursoB->course_id,
            ['context_token' => str_repeat('a', 64)])->assertStatus(409);
        $otro = $this->crearCursoCiclo($this->otra->school_id);
        $this->cursoB->AcademicYear->update(['status' => 1]);
        $otro->AcademicYear->update(['status' => 1]);
        $antes = Cursos::count();
        $this->postJson(route('school.courses.create'), ['curso' => 'No crear ambiguo', 'nivel' => 'Secundaria',
            'orientacion_id' => $this->cursoB->Cursos->orientation, 'context_token' => str_repeat('a', 64)])->assertStatus(409);
        $this->assertSame($antes, Cursos::count());
        $this->assertNotNull($this->cursoB->fresh());
    }

    public function test_docente_con_dos_instituciones_no_acumula_materias_ni_permisos_de_colegio(): void
    {
        $docenteA = Profesors::create(['school_user_id' => $this->membresia->id, 'user_id' => $this->usuario->id, 'school_id' => $this->escuela->id]);
        $docenteB = Profesors::create(['school_user_id' => $this->otra->id, 'user_id' => $this->usuario->id, 'school_id' => $this->otra->school_id]);
        $this->asignarRol('Docente', $this->otra);
        foreach ([[$docenteA, $this->materiaA], [$docenteB, $this->materiaB]] as [$docente, $materia]) {
            DB::table('subject_teacher')->insert(['teacher_id' => $docente->id, 'subject_courses_id' => $materia->id]);
        }
        $foroA = $this->foro($this->materiaA);
        $foroB = $this->foro($this->materiaB);
        $this->entrar($this->usuario, $this->otra->school_id, 'Docente');
        $this->get(route('forums.show', $foroB->id))->assertOk();
        $this->get(route('forums.show', $foroA->id))->assertNotFound();
        $this->get(route('school.alumnos.index'))->assertForbidden();
        $this->get(route('docente.dashboard'))->assertOk();
    }

    public function test_relacion_de_alumnos_vigentes_del_curso_admite_carga_anticipada(): void
    {
        $alumno = $this->perfil('Alumno', $this->otra->school_id);
        $ajeno = $this->perfil('Alumno', $this->escuela->id);
        foreach ([$alumno, $ajeno] as $perfil) {
            AcademicYearCourseStudent::create(['student_id' => $perfil->id, 'academic_year_course_id' => $this->cursoB->id, 'status' => 'cursando']);
        }
        $this->cursoB->AcademicYear->update(['status' => 1]);
        $this->assertSame([$alumno->id], $this->cursoB->Cursos->studentsInCurrentYear->modelKeys());
        $cargado = Cursos::with('students', 'studentsInCurrentYear')->findOrFail($this->cursoB->course_id);
        $this->assertCount(1, $cargado->students);
        $this->assertSame([$alumno->id], $cargado->studentsInCurrentYear->modelKeys());
    }

    public function test_adjunto_de_foro_revalida_la_asignacion_docente(): void
    {
        Storage::fake('local');
        $foro = $this->foro($this->materiaB);
        $mensaje = ForumMessage::create(['forum_id' => $foro->id, 'user_id' => $this->usuario->id, 'body' => 'Mensaje']);
        Storage::disk('local')->put('private/ave012/foros/prueba.txt', 'Contenido privado');
        $adjunto = \App\Models\ForumMessageAttachment::create(['forum_message_id' => $mensaje->id,
            'file_path' => 'private/ave012/foros/prueba.txt', 'file_name' => 'prueba.txt']);
        $this->get(route('adjuntos.descargar', ['foro', $adjunto->id]))->assertOk();
        $docente = $this->perfil('Docente', $this->otra->school_id);
        $this->entrar($docente->user, $this->otra->school_id, 'Docente');
        $this->get(route('adjuntos.descargar', ['foro', $adjunto->id]))->assertForbidden();
        DB::table('subject_teacher')->insert(['teacher_id' => $docente->id, 'subject_courses_id' => $this->materiaB->id]);
        $this->get(route('adjuntos.descargar', ['foro', $adjunto->id]))->assertOk();
        DB::table('subject_teacher')->where('teacher_id', $docente->id)->update(['finalizada_at' => now()]);
        $this->get(route('adjuntos.descargar', ['foro', $adjunto->id]))->assertForbidden();
    }

    public function test_imagen_de_foro_se_visualiza_solo_con_acceso_autorizado(): void
    {
        Storage::fake('local');
        $foro = $this->foro($this->materiaB);
        $mensaje = ForumMessage::create(['forum_id' => $foro->id, 'user_id' => $this->usuario->id, 'body' => 'Imagen QA']);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
        Storage::disk('local')->put('private/ave012/foros/imagen.png', $png);
        Storage::disk('local')->put('private/ave012/foros/documento.pdf', '%PDF-1.4');
        Storage::disk('local')->put('private/ave012/foros/falso.png', '<html>Documento</html>');
        $imagen = $mensaje->attachments()->create(['file_path' => 'private/ave012/foros/imagen.png', 'file_name' => 'imagen.png', 'mime_type' => 'image/png']);
        $documento = $mensaje->attachments()->create(['file_path' => 'private/ave012/foros/documento.pdf', 'file_name' => 'documento.pdf', 'mime_type' => 'application/pdf']);
        $falso = $mensaje->attachments()->create(['file_path' => 'private/ave012/foros/falso.png', 'file_name' => 'falso.png', 'mime_type' => 'image/png']);
        $urlImagen = route('adjuntos.descargar', ['foro', $imagen->id, 'imagen' => 1]);
        $urlDocumento = route('adjuntos.descargar', ['foro', $documento->id]);

        $this->get(route('forums.show', $foro->id))->assertOk()
            ->assertSee('src="'.$urlImagen.'"', false)->assertSee('href="'.$urlImagen.'"', false)
            ->assertSee('href="'.$urlDocumento.'"', false)->assertDontSee('private/ave012/foros/imagen.png');
        $respuesta = $this->get($urlImagen)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'inline; filename=imagen.png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($png, $respuesta->streamedContent());
        $this->get(route('adjuntos.descargar', ['foro', $imagen->id]))->assertDownload('imagen.png');
        $this->get($urlDocumento)->assertDownload('documento.pdf');
        $this->get($urlDocumento.'?imagen=1')->assertDownload('documento.pdf');
        $this->get(route('adjuntos.descargar', ['foro', $falso->id, 'imagen' => 1]))->assertDownload('falso.png');

        $docente = $this->perfil('Docente', $this->otra->school_id);
        $this->entrar($docente->user, $this->otra->school_id, 'Docente');
        $this->get($urlImagen)->assertForbidden();
        DB::table('subject_teacher')->insert(['teacher_id' => $docente->id, 'subject_courses_id' => $this->materiaB->id]);
        $this->get($urlImagen)->assertOk();
        $this->entrar($this->usuario, $this->escuela->id, 'Colegio');
        $this->get($urlImagen)->assertForbidden();
    }

    public function test_envio_grupal_no_incluye_usuarios_de_otra_institucion(): void
    {
        $destino = $this->perfil('Alumno', $this->otra->school_id);
        $ajeno = $this->perfil('Alumno', $this->escuela->id);
        $this->postJson(route('mensajes.send'), ['to' => 'role:Alumno', 'subject' => 'Grupo-B-AVE012',
            'message' => 'Para el grupo autorizado', 'context_token' => str_repeat('a', 64)])->assertOk();
        $mensaje = Emails::where('subject', 'Grupo-B-AVE012')->sole();
        $this->assertSame([$destino->user_id], $mensaje->recipients()->pluck('recipient_id')->all());
        Notification::assertSentTo($destino->user, AnnouncementNotification::class);
        Notification::assertNotSentTo($ajeno->user, AnnouncementNotification::class);
        $tercero = $this->perfil('Alumno', $this->otra->school_id);
        $this->entrar($tercero->user, $this->otra->school_id, 'Alumno');
        $this->get(route('mensajes.show', $mensaje->id))->assertNotFound();
        $antes = Emails::count();
        $this->postJson(route('mensajes.reply', $mensaje->id), ['body' => 'No guardar',
            'context_token' => str_repeat('a', 64)])->assertNotFound();
        $this->assertSame($antes, Emails::count());
    }

    public function test_rol_familiar_no_acumula_el_acceso_academico_del_colegio(): void
    {
        $this->asignarRol('Padre', $this->otra);
        $foro = $this->foro($this->materiaB);
        $this->entrar($this->usuario, $this->otra->school_id, 'Padre');
        $this->get(route('forums.show', $foro->id))->assertForbidden();
        $this->get(route('school.alumnos.index'))->assertForbidden();
        $this->get(route('school.docentes.index'))->assertForbidden();
        $this->get(route('responsabilidades.index'))->assertOk();
    }

    public function test_curso_primario_valida_la_orientacion_exigida_por_el_esquema_sin_escrituras_parciales(): void
    {
        $antes = Cursos::count();
        $datosCurso = ['curso' => 'Curso-primario-AVE012', 'nivel' => 'Primaria', 'context_token' => str_repeat('a', 64)];
        $this->postJson(route('school.courses.create'), $datosCurso)->assertUnprocessable();
        $this->assertSame($antes, Cursos::count());
        $this->post(route('school.courses.create'), $datosCurso + ['orientacion_id' => $this->cursoB->Cursos->orientation])->assertRedirect();
        $curso = Cursos::where('name', 'Curso-primario-AVE012')->sole();
        $docente = $this->perfil('Docente', $this->otra->school_id);
        $datos = $this->datosMateria($docente, ['curso_id' => $curso->id, 'academic_year_course_id' => $curso->academicYearCourses()->sole()->id]);
        $this->postJson(route('school.materias.store'), $datos)->assertRedirect();
        $this->assertDatabaseHas('materias', ['nombre' => $datos['name'], 'school_id' => $this->otra->school_id]);
        $this->getJson(route('school.materias.data'))->assertOk()->assertSee($datos['name'])->assertDontSee($this->materiaA->nombre);
    }

    public function test_error_posterior_al_adjunto_revierte_filas_y_elimina_solo_el_archivo_nuevo(): void
    {
        Storage::fake('local');
        $destino = $this->perfil('Alumno', $this->otra->school_id);
        $antes = Emails::count();
        $adjuntos = EmailsAttachments::count();
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('Fallo controlado de prueba'));
        $this->withoutExceptionHandling();
        try {
            $this->post(route('mensajes.send'), ['to' => (string) $destino->user_id, 'subject' => 'No persistir',
                'message' => 'Prueba transaccional', 'context_token' => str_repeat('a', 64),
                'attachments' => [\Illuminate\Http\UploadedFile::fake()->create('prueba.pdf', 3, 'application/pdf')]], ['Accept' => 'application/json']);
            $this->fail('La operación debía fallar.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Fallo controlado de prueba', $error->getMessage());
        }
        $this->assertSame($antes, Emails::count());
        $this->assertSame($adjuntos, EmailsAttachments::count());
        $this->assertSame([], Storage::disk('local')->allFiles('private/ave012/mensajes'));
    }
}

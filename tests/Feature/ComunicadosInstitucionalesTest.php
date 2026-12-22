<?php

namespace Tests\Feature;

use App\Models\AcademicYearCourseStudent;
use App\Models\Comunicado;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\Students;
use App\Models\User;
use App\Notifications\ComunicadoPublicadoNotification;
use App\Services\InstitutionRoleService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\InstitutionTestCase;

class ComunicadosInstitucionalesTest extends InstitutionTestCase
{
    private function colegio(): void
    {
        $this->rol = $this->asignarRol('Colegio', $this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto());
    }

    private function alumno($curso): array
    {
        $usuario = User::create(['name' => 'Alumno QA', 'email' => uniqid().'@example.test', 'password' => bcrypt('prueba')]);
        $membresia = SchoolUser::create(['user_id' => $usuario->id, 'school_id' => $curso->Cursos->school_id, 'status' => 'activa']);
        SchoolUserPeriod::crearVigencia($membresia, ['starts_at' => now()->subDay()]);
        $rol = Role::firstOrCreate(['name' => 'Alumno', 'team_id' => $membresia->school_id, 'guard_name' => 'web']);
        app(InstitutionRoleService::class)->asignar($usuario, $membresia, 'Alumno');
        $alumno = Students::create(['school_user_id' => $membresia->id, 'user_id' => $usuario->id, 'school_id' => $membresia->school_id]);
        AcademicYearCourseStudent::create(['student_id' => $alumno->id, 'academic_year_course_id' => $curso->id, 'status' => 'cursando']);
        return [$usuario, $rol, $membresia];
    }

    public function test_publicacion_borrador_curso_comentarios_archivado_y_adjuntos(): void
    {
        Notification::fake();
        Storage::fake('local');
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $otroCurso = $this->crearCursoCiclo($this->escuela->id);
        [$alumno, $rol, $membresia] = $this->alumno($curso);
        [$excluido, $rolExcluido, $membresiaExcluida] = $this->alumno($otroCurso);
        $this->colegio();
        $this->get(route('comunicados.create'))->assertOk()->assertSee($curso->Cursos->name);
        $datos = ['titulo' => 'Comunicado QA', 'contenido' => '<script>texto</script>', 'to' => ['course:'.$curso->course_id.':Alumno'], 'comentarios_habilitados' => 1, 'destacado' => 1];
        $this->post(route('comunicados.store'), $datos + ['accion' => 'borrador', 'attachments' => [UploadedFile::fake()->image('imagen.png')]] + $this->camposContexto())->assertRedirect();
        $comunicado = Comunicado::where('school_id', $this->escuela->id)->sole();
        $adjunto = $comunicado->adjuntos()->sole();
        Notification::assertNothingSent();
        $this->actingAs($alumno)->withSession($this->contexto($rol, $membresia));
        $this->get(route('comunicados.show', $comunicado->id))->assertNotFound();
        $this->get(route('comunicados.attachment', [$comunicado->id, $adjunto->id]))->assertNotFound();
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->get(route('comunicados.edit', $comunicado->id))->assertOk()->assertSee('course:'.$curso->course_id.':Alumno');
        $this->put(route('comunicados.update', $comunicado->id), $datos + ['accion' => 'publicar'] + $this->camposContexto())->assertRedirect();
        Notification::assertSentTo($alumno, ComunicadoPublicadoNotification::class);
        Notification::assertNotSentTo($excluido, ComunicadoPublicadoNotification::class);
        $this->actingAs($excluido)->withSession($this->contexto($rolExcluido, $membresiaExcluida));
        $this->get(route('comunicados.show', $comunicado->id))->assertNotFound();
        $this->actingAs($alumno)->withSession($this->contexto($rol, $membresia));
        $this->get(route('comunicados.index', ['q' => 'Comunicado QA']))->assertOk()->assertSee('Comunicado QA')->assertSee('&lt;script&gt;texto&lt;/script&gt;', false);
        $this->get(route('comunicados.attachment', [$comunicado->id, $adjunto->id, 'imagen' => 1]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('comunicados.create'))->assertForbidden();
        $this->post(route('comunicados.comment', $comunicado->id), ['contenido' => 'Comentario QA', 'context_token' => str_repeat('a', 64)])->assertRedirect();
        $this->get(route('comunicados.show', $comunicado->id))->assertOk()->assertSee('Comentario QA');
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->patch(route('comunicados.archive', $comunicado->id), $this->camposContexto())->assertRedirect();
        $this->actingAs($alumno)->withSession($this->contexto($rol, $membresia));
        $this->get(route('comunicados.show', $comunicado->id))->assertNotFound();
    }

    public function test_aislamiento_institucional_y_destinatarios_invalidos(): void
    {
        $otra = $this->segundaInstitucion();
        $cursoAjeno = $this->crearCursoCiclo($otra->school_id);
        $comunicado = Comunicado::create(['school_id' => $otra->school_id, 'user_id' => $this->usuario->id, 'titulo' => 'Privado', 'destinatarios' => ['0'], 'publicado_at' => now()]);
        $this->colegio();
        $this->get(route('comunicados.show', $comunicado->id))->assertNotFound();
        $this->get(route('comunicados.edit', $comunicado->id))->assertNotFound();
        $this->postJson(route('comunicados.store'), ['accion' => 'publicar', 'titulo' => 'Prueba', 'contenido' => 'Prueba', 'to' => ['course:'.$cursoAjeno->course_id]] + $this->camposContexto())->assertUnprocessable();
        $this->get(route('comunicados.index'))->assertOk()->assertDontSee('Privado');
    }

    public function test_notificaciones_reales_busqueda_paginacion_y_comentarios_cerrados(): void
    {
        $curso = $this->crearCursoCiclo($this->escuela->id);
        [$alumno, $rol, $membresia] = $this->alumno($curso);
        $this->colegio();
        $datos = ['accion' => 'publicar', 'titulo' => 'Aviso de prueba', 'contenido' => 'Contenido QA', 'to' => ['role:Alumno']];
        $this->post(route('comunicados.store'), $datos + $this->camposContexto())->assertRedirect();
        $comunicado = Comunicado::where('school_id', $this->escuela->id)->sole();
        $this->assertCount(1, $alumno->unreadNotifications);
        for ($numero = 1; $numero <= 11; $numero++) {
            Comunicado::create(['school_id' => $this->escuela->id, 'user_id' => $this->usuario->id, 'titulo' => 'Aviso '.$numero,
                'destinatarios' => ['role:Alumno'], 'publicado_at' => now()]);
        }
        $this->actingAs($alumno)->withSession($this->contexto($rol, $membresia));
        $this->get(route('notifications.index'))->assertOk()->assertSee('Aviso de prueba');
        $this->get(route('comunicados.index', ['q' => 'Aviso', 'page' => 2]))->assertOk()->assertSee('Aviso de prueba');
        $this->get(route('comunicados.show', $comunicado->id))->assertOk()->assertSee('Comentarios cerrados.');
        $this->assertCount(0, $alumno->unreadNotifications()->get());
        $this->postJson(route('comunicados.comment', $comunicado->id), ['contenido' => 'Prohibido', 'context_token' => str_repeat('a', 64)])->assertForbidden();
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->post(route('comunicados.store'), ['accion' => 'borrador'] + $this->camposContexto())->assertRedirect();
        $borrador = Comunicado::where('school_id', $this->escuela->id)->whereNull('publicado_at')->sole();
        $this->delete(route('comunicados.discard', $borrador->id), $this->camposContexto())->assertRedirect();
        $this->assertModelMissing($borrador);
        $this->patch(route('comunicados.archive', $comunicado->id), $this->camposContexto())->assertRedirect();
        $this->actingAs($alumno)->withSession($this->contexto($rol, $membresia));
        $this->get(route('notifications.index'))->assertOk()->assertDontSee('Aviso de prueba');
    }
}

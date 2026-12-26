<?php

namespace Tests\Feature;

use App\Models\ChatConversacion;
use App\Models\ChatMensaje;
use App\Models\ResponsabilidadAlumno;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\Students;
use App\Models\User;
use App\Notifications\ChatMensajeNotification;
use App\Services\InstitutionRoleService;
use App\Services\NotificacionesInstitucionalesService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\InstitutionTestCase;

class ChatInstitucionalTest extends InstitutionTestCase
{
    private function participante(string $nombre, ?int $institucion = null): array
    {
        $usuario = User::create(['name' => 'Participante '.$nombre, 'email' => uniqid().'@example.test', 'password' => bcrypt('prueba')]);
        $membresia = SchoolUser::create(['user_id' => $usuario->id, 'school_id' => $institucion ?? $this->escuela->id, 'status' => 'activa']);
        SchoolUserPeriod::crearVigencia($membresia, ['starts_at' => now()->subDay()]);
        $rol = Role::firstOrCreate(['name' => $nombre, 'team_id' => $membresia->school_id, 'guard_name' => 'web']);
        app(InstitutionRoleService::class)->asignar($usuario, $membresia, $nombre);
        $periodo = $membresia->rolePeriods()->where('role_id', $rol->id)->sole();
        return [$usuario, $rol, $membresia, $periodo];
    }

    private function colegio(): void
    {
        $this->rol = $this->asignarRol('Colegio', $this->membresia);
        $this->actingAs($this->usuario)->withSession($this->contexto());
    }

    public function test_conversacion_unica_envio_idempotente_lectura_notificaciones_y_adjuntos(): void
    {
        Storage::fake('local');
        [$alumno, $rol, $membresia, $periodo] = $this->participante('Alumno');
        $this->colegio();
        $this->get(route('chat.index'))->assertOk()->assertSee('Chat institucional');
        $this->getJson(route('chat.destinatarios'))->assertOk()->assertJsonFragment(['id' => $periodo->id]);
        $datos = ['destinatario' => $periodo->id] + $this->camposContexto();
        $id = $this->postJson(route('chat.crear'), $datos)->assertOk()->json('id');
        $this->postJson(route('chat.crear'), $datos)->assertOk()->assertJson(['id' => $id]);
        $envio = ['contenido' => 'Hola <script>', 'envio_id' => (string) Str::uuid(), 'adjuntos' => [UploadedFile::fake()->image('qa.png')]] + $this->camposContexto();
        $mensaje = $this->post(route('chat.enviar', $id), $envio)->assertOk()->json('id');
        $this->post(route('chat.enviar', $id), $envio)->assertOk()->assertJson(['id' => $mensaje]);
        $this->assertSame(1, ChatMensaje::where('conversacion_id', $id)->count());
        $adjunto = ChatMensaje::findOrFail($mensaje)->adjuntos()->sole();
        $this->assertNotNull($alumno->notifications()->where('type', ChatMensajeNotification::class)->first());
        $this->actingAs($alumno)->withSession($this->contexto($rol, $membresia));
        $this->postJson(route('chat.crear'), ['destinatario' => $this->contexto()['institution_context']['role_period_id'], 'context_token' => str_repeat('a',64)])->assertOk()->assertJson(['id' => $id]);
        $this->getJson(route('chat.conversaciones'))->assertOk()->assertJsonFragment(['pendientes' => 1]);
        $this->getJson(route('chat.historial', $id))->assertOk()->assertJsonFragment(['contenido' => 'Hola <script>', 'propio' => false]);
        $this->get(route('chat.adjunto', [$id, $adjunto->id, 'imagen' => 1]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->postJson(route('chat.lectura', $id), ['hasta' => $mensaje, 'context_token' => str_repeat('a',64)])->assertOk();
        $this->getJson(route('chat.conversaciones'))->assertOk()->assertJsonFragment(['pendientes' => 0]);
        $this->assertNotNull(ChatMensaje::findOrFail($mensaje)->leido_at);
        $this->assertSame(0, $alumno->unreadNotifications()->count());
        $this->assertSame(1, ChatConversacion::where('school_id', $this->escuela->id)->count());
        $this->actingAs($this->usuario)->withSession($this->contexto());
        DB::table('school_user_role_periods')->where('id', $periodo->id)->update(['status' => 'revocada']);
        $this->getJson(route('chat.historial', $id))->assertNotFound();
        $this->get(route('chat.adjunto', [$id, $adjunto->id]))->assertNotFound();
        $this->assertSame(1, ChatMensaje::where('conversacion_id', $id)->count());
    }

    public function test_aislamiento_roles_contexto_y_paginacion(): void
    {
        [$alumno, $rol, $membresia, $periodo] = $this->participante('Alumno');
        [, , , $otroAlumno] = $this->participante('Alumno');
        $otra = $this->segundaInstitucion();
        [, , , $ajeno] = $this->participante('Alumno', $otra->school_id);
        $this->colegio();
        $this->postJson(route('chat.crear'), ['destinatario' => $ajeno->id] + $this->camposContexto())->assertForbidden();
        $id = $this->postJson(route('chat.crear'), ['destinatario' => $periodo->id] + $this->camposContexto())->assertOk()->json('id');
        $conversacion = ChatConversacion::findOrFail($id);
        for ($i = 1; $i <= 35; $i++) {
            $conversacion->mensajes()->create(['remitente' => $periodo->id, 'contenido' => 'Mensaje '.$i, 'envio_id' => (string) Str::uuid()]);
        }
        $primera = $this->getJson(route('chat.historial', $id))->assertOk()->assertJsonCount(30, 'mensajes')->assertJson(['mas' => true])->json('mensajes');
        $this->getJson(route('chat.historial', [$id, 'antes' => $primera[0]['id']]))->assertOk()->assertJsonCount(5, 'mensajes')->assertJson(['mas' => false]);
        $this->getJson(route('chat.historial', [$id, 'despues' => end($primera)['id']]))->assertOk()->assertJsonCount(0, 'mensajes');
        $this->getJson(route('chat.historial', $id), ['X-Context-School' => $otra->school_id])->assertStatus(409);
        $rolOtro = $this->asignarRol('Colegio', $otra);
        $this->post(route('institution.context.switch'), ['school_id' => $otra->school_id,
            'role_id' => $rolOtro->id, 'context_token' => str_repeat('a', 64)])->assertRedirect();
        $this->getJson(route('chat.conversaciones'))->assertOk()->assertExactJson([]);
        $this->getJson(route('chat.historial', $id))->assertNotFound();
        $this->getJson(route('chat.historial', $id), ['X-Context-Token' => str_repeat('a', 64)])->assertStatus(409);
        $this->actingAs($alumno)->withSession($this->contexto($rol, $membresia));
        $this->postJson(route('chat.crear'), ['destinatario' => $otroAlumno->id, 'context_token' => str_repeat('a',64)])->assertForbidden();
        $this->postJson(route('chat.enviar', $id), ['contenido' => 'Nuevo', 'envio_id' => (string) Str::uuid(), 'context_token' => 'viejo'])->assertStatus(409);
    }
    public function test_docente_alumno_requiere_asignacion_e_inscripcion_vigentes(): void
    {
        [$alumno, $rol, $membresia, $periodo] = $this->participante('Alumno');
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $docente = \App\Models\Profesors::create(['school_user_id' => $this->membresia->id, 'user_id' => $this->usuario->id, 'school_id' => $this->escuela->id]);
        $perfil = \App\Models\Students::create(['school_user_id' => $membresia->id, 'user_id' => $alumno->id, 'school_id' => $this->escuela->id]);
        $materia = \App\Models\Materias::create(['school_id' => $this->escuela->id, 'curso_id' => $curso->course_id, 'nombre' => 'Chat QA', 'code_materia' => 'CHAT-QA']);
        \App\Models\AcademicYearCourseMateria::create(['academic_year_course_id' => $curso->id, 'materia_id' => $materia->id]);
        \App\Models\AcademicYearCourseStudent::create(['student_id' => $perfil->id, 'academic_year_course_id' => $curso->id, 'status' => 'cursando']);
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $datos = ['destinatario' => $periodo->id] + $this->camposContexto();
        $this->postJson(route('chat.crear'), $datos)->assertForbidden();
        DB::table('subject_teacher')->insert(['teacher_id' => $docente->id, 'subject_courses_id' => $materia->id]);
        $id = $this->postJson(route('chat.crear'), $datos)->assertOk()->json('id');
        $this->postJson(route('chat.enviar', $id), ['contenido' => 'Prueba', 'envio_id' => (string) Str::uuid()] + $this->camposContexto())->assertOk();
        $this->postJson(route('chat.enviar', $id), ['contenido' => 'Prueba', 'envio_id' => (string) Str::uuid()] + $this->camposContexto())->assertStatus(429);
        DB::table('subject_teacher')->where('teacher_id', $docente->id)->update(['finalizada_at' => now()]);
        $this->getJson(route('chat.historial', $id))->assertNotFound();
        $this->actingAs($alumno)->withSession($this->contexto($rol, $membresia));
        $this->getJson(route('chat.historial', $id))->assertNotFound();
        $this->assertSame(1, ChatMensaje::where('conversacion_id', $id)->count());
    }

    public function test_superadmin_y_padre_sin_responsabilidad_quedan_excluidos(): void
    {
        $this->colegio();
        [, , , $padre] = $this->participante('Padre');
        $this->postJson(route('chat.crear'), ['destinatario' => $padre->id] + $this->camposContexto())->assertForbidden();
        $global = Role::firstOrCreate(['name' => 'Superadmin', 'team_id' => 0, 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert(['team_id' => 0, 'role_id' => $global->id, 'model_type' => User::class, 'model_id' => $this->usuario->id]);
        $this->get(route('chat.index'))->assertForbidden();
        $this->getJson(route('chat.conversaciones'))->assertForbidden();
    }

    public function test_lista_condicional_busqueda_literal_y_lectura_parcial_entre_roles(): void
    {
        $rolDocente = $this->rol;
        $this->colegio();
        [$alumno, $rol, $membresia, $periodo] = $this->participante('Alumno');
        [, , , $otro] = $this->participante('Alumno');
        $alumno->update(['name' => 'María']);
        $avisos = app(NotificacionesInstitucionalesService::class);
        $recibidos = [];
        foreach ([$periodo, $otro] as $destino) {
            $id = $this->postJson(route('chat.crear'), ['destinatario' => $destino->id] + $this->camposContexto())
                ->assertOk()->json('id');
            $chat = ChatConversacion::findOrFail($id);
            foreach ($destino === $periodo ? ['Avance 50%_curso', 'Segunda entrega'] : ['Avance 500 curso'] as $texto) {
                $mensaje = $chat->mensajes()->create(['remitente' => $destino->id, 'contenido' => $texto, 'envio_id' => (string) Str::uuid()]);
                $avisos->chatEnviado($chat, $mensaje, $this->usuario);
                $recibidos[] = $mensaje;
            }
        }
        [$primero, $segundo, $ajeno] = $recibidos;
        $id = $primero->conversacion_id;
        $this->get(route('chat.index', ['conversacion' => $id]))->assertOk()
            ->assertSee('data-chat-mensaje="'.$primero->id.'"', false);
        $lista = $this->getJson(route('chat.conversaciones'))->assertOk()->assertJsonCount(2)
            ->assertJsonFragment(['ultimo' => 'Segunda entrega', 'pendientes' => 2])->assertHeader('ETag');
        $cabecera = ['If-None-Match' => $lista->headers->get('ETag')];
        $this->getJson(route('chat.conversaciones'), $cabecera)->assertStatus(304);
        foreach (['%_', 'maria'] as $termino) {
            $this->getJson(route('chat.conversaciones', ['q' => $termino]))->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $id);
        }
        $this->getJson(route('chat.destinatarios', ['q' => 'MARIA']))->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $periodo->id);
        $this->getJson(route('chat.historial', [$id, 'antes' => $segundo->id, 'despues' => $primero->id]))->assertStatus(422);
        $this->postJson(route('chat.lectura', $id), ['hasta' => $ajeno->id] + $this->camposContexto())->assertNotFound();
        $this->assertCount(3, $avisos->visibles($this->usuario, true));
        $this->postJson(route('chat.lectura', $id), ['hasta' => $primero->id] + $this->camposContexto())->assertOk();
        $this->assertNotNull($primero->fresh()->leido_at);
        $this->assertNull($segundo->fresh()->leido_at);
        $this->assertEqualsCanonicalizing([$segundo->id, $ajeno->id], $avisos->visibles($this->usuario, true)->pluck('data.mensaje_id')->all());
        $this->getJson(route('chat.conversaciones'), $cabecera)->assertOk()->assertJsonFragment(['pendientes' => 1]);
        $this->withSession($this->contexto($rolDocente));
        $this->getJson(route('chat.conversaciones'))->assertOk()->assertExactJson([]);
        $this->getJson(route('chat.historial', $id))->assertNotFound();
        $this->assertCount(0, $avisos->visibles($this->usuario));
        $this->actingAs($alumno)->withSession($this->contexto($rol, $membresia));
        $this->getJson(route('chat.historial', [$id, 'despues' => $primero->id]))->assertOk()
            ->assertJsonPath('leido_hasta', $primero->id)->assertJsonCount(1, 'mensajes')->assertJsonPath('mensajes.0.leido', false);
    }

    public function test_adjuntos_repetidos_tipo_real_y_limite_por_remitente(): void
    {
        Storage::fake('local');
        $this->colegio();
        [, , , $destino] = $this->participante('Docente');
        [, , , $otro] = $this->participante('Alumno');
        $id = $this->postJson(route('chat.crear'), ['destinatario' => $destino->id] + $this->camposContexto())->assertOk()->json('id');
        $segundo = $this->postJson(route('chat.crear'), ['destinatario' => $otro->id] + $this->camposContexto())->assertOk()->json('id');
        $archivos = [UploadedFile::fake()->image('foto.png'), UploadedFile::fake()->createWithContent('aviso.txt', 'Aviso de prueba')];
        $envio = ['adjuntos' => $archivos, 'envio_id' => (string) Str::uuid()] + $this->camposContexto();
        $mensaje = $this->post(route('chat.enviar', $id), $envio)->assertOk()->json('id');
        $repetido = ['adjuntos' => array_reverse($archivos), 'envio_id' => (string) Str::uuid()] + $this->camposContexto();
        $this->post(route('chat.enviar', $id), $repetido)->assertStatus(429);
        $this->post(route('chat.enviar', $segundo), $envio)->assertStatus(409);
        $original = ChatMensaje::findOrFail($mensaje);
        [$imagen, $documento] = $original->adjuntos()->orderBy('id')->get();
        $this->get(route('chat.adjunto', [$segundo, $imagen->id]))->assertNotFound();
        $url = route('chat.adjunto', [$id, $imagen->id, 'imagen' => 1]);
        $respuesta = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline', $respuesta->headers->get('Content-Disposition'));
        $documento->update(['mime_type' => 'image/png']);
        $this->get(route('chat.adjunto', [$id, $documento->id, 'imagen' => 1]))->assertOk()->assertDownload('aviso.txt');
        $this->assertCount(2, Storage::disk('local')->allFiles('private/ave012/chat'));
        for ($i = 1; $i < 20; $i++) {
            ChatMensaje::create(['conversacion_id' => $id, 'remitente' => $original->remitente,
                'contenido' => 'Aviso '.$i, 'envio_id' => (string) Str::uuid()]);
        }
        $otroEnvio = ['contenido' => 'Otro aviso', 'envio_id' => (string) Str::uuid()] + $this->camposContexto();
        $this->postJson(route('chat.enviar', $segundo), $otroEnvio)->assertStatus(429);
        $this->post(route('chat.enviar', $id), $envio)->assertOk()->assertJsonPath('id', $mensaje);
        $this->assertSame(20, ChatMensaje::where('remitente', $original->remitente)->count());
        $this->travel(61)->seconds();
        $this->postJson(route('chat.enviar', $segundo), $otroEnvio)->assertOk();
    }

    public function test_limite_de_texto_y_saltos_de_linea_en_formulario(): void
    {
        $this->colegio();
        [$alumno, , , $periodo] = $this->participante('Alumno');
        $id = $this->postJson(route('chat.crear'), ['destinatario' => $periodo->id] + $this->camposContexto())->assertOk()->json('id');
        $ruta = route('chat.enviar', $id);
        $linea = str_repeat('á', 4998);
        $envio = ['contenido' => $linea."\r\nA", 'envio_id' => (string) Str::uuid()] + $this->camposContexto();
        $mensaje = $this->post($ruta, $envio, ['Accept' => 'application/json'])->assertOk()->json('id');
        $this->assertSame($linea."\nA", ChatMensaje::findOrFail($mensaje)->contenido);
        $this->postJson($ruta, ['contenido' => $linea."\nA", 'envio_id' => (string) Str::uuid()] + $this->camposContexto())
            ->assertStatus(429);
        foreach ([$linea."\r\nAB", " \r\n ", ['mensaje']] as $invalido) {
            $this->postJson($ruta, ['contenido' => $invalido, 'envio_id' => (string) Str::uuid()] + $this->camposContexto())
                ->assertStatus(422)->assertJsonValidationErrors('contenido');
        }
        $this->assertSame(1, ChatMensaje::where('conversacion_id', $id)->count());
        $this->assertSame(1, $alumno->unreadNotifications()->where('type', ChatMensajeNotification::class)->count());
    }

    public function test_rechaza_archivos_con_nombre_tipo_tamano_o_cantidad_invalidos(): void
    {
        Storage::fake('local');
        $this->colegio();
        [$docente, , , $periodo] = $this->participante('Docente');
        $id = $this->postJson(route('chat.crear'), ['destinatario' => $periodo->id] + $this->camposContexto())->assertOk()->json('id');
        $ruta = route('chat.enviar', $id);
        $archivos = [
            UploadedFile::fake()->create('informe.pdf', 10241, 'application/pdf'),
            UploadedFile::fake()->create('foto.png', 5, 'text/html'),
            UploadedFile::fake()->create('documento.html', 1, 'text/plain'),
            UploadedFile::fake()->create(str_repeat('a', 252).'.txt', 1, 'text/plain'),
        ];
        foreach ($archivos as $archivo) {
            $this->post($ruta, ['adjuntos' => [$archivo], 'envio_id' => (string) Str::uuid()] + $this->camposContexto(),
                ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('adjuntos.0');
        }
        $seis = array_fill(0, 6, UploadedFile::fake()->createWithContent('nota.txt', 'Nota de clase'));
        $this->post($ruta, ['adjuntos' => $seis, 'envio_id' => (string) Str::uuid()] + $this->camposContexto(),
            ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('adjuntos');
        $this->assertSame(0, ChatMensaje::where('conversacion_id', $id)->count());
        $this->assertSame(0, $docente->unreadNotifications()->where('type', ChatMensajeNotification::class)->count());
        $this->assertEmpty(Storage::disk('local')->allFiles('private/ave012/chat'));
        $adjuntos = [UploadedFile::fake()->createWithContent('Reunión.TXT', 'Temas del programa')];
        $mensaje = $this->post($ruta, ['adjuntos' => $adjuntos, 'envio_id' => (string) Str::uuid()] + $this->camposContexto(),
            ['Accept' => 'application/json'])->assertOk()->json('id');
        $archivo = ChatMensaje::findOrFail($mensaje)->adjuntos()->sole();
        $respuesta = $this->get(route('chat.adjunto', [$id, $archivo->id]))->assertOk()->assertDownload();
        $this->assertStringContainsString(rawurlencode('Reunión.TXT'), $respuesta->headers->get('Content-Disposition'));
    }

    public function test_cierre_de_responsabilidad_oculta_chat_y_notificaciones_sin_borrar_historial(): void
    {
        $this->colegio();
        [$padre, $rol, $membresia, $periodo] = $this->participante('Padre');
        [$alumno, , $membresiaAlumno] = $this->participante('Alumno');
        $padre->forceFill(['email_verified_at' => now()])->save();
        $alumno->update(['fecha_nacimiento' => now()->subYears(12)->toDateString()]);
        $perfil = Students::create(['school_user_id' => $membresiaAlumno->id, 'user_id' => $alumno->id, 'school_id' => $this->escuela->id]);
        $responsabilidad = ResponsabilidadAlumno::create([
            'id' => (string) Str::uuid(), 'school_id' => $this->escuela->id, 'student_id' => $perfil->id,
            'destinatario_id' => $padre->id, 'school_user_id' => $membresia->id, 'solicitada_por' => $this->usuario->id,
            'rol_solicitante_id' => $this->rol->id, 'email_hash' => hash('sha256', $padre->email),
            'parentesco_declarado' => 'Padre', 'estado' => 'aceptada', 'aprobada_at' => now(), 'aceptada_at' => now(),
            'expires_at' => now()->addDay(),
        ]);
        DB::table('periodos_responsabilidades')->insert([
            'responsabilidad_id' => $responsabilidad->id, 'perfil_periodo_id' => $perfil->periodoAbierto()->value('id'),
            'inicio' => now(), 'motivo' => 'Prueba de acceso al chat', 'created_by' => $this->usuario->id,
        ]);
        $id = $this->postJson(route('chat.crear'), ['destinatario' => $periodo->id] + $this->camposContexto())->assertOk()->json('id');
        $envio = ['contenido' => 'Reunión de familias', 'envio_id' => (string) Str::uuid()] + $this->camposContexto();
        $mensaje = $this->postJson(route('chat.enviar', $id), $envio)->assertOk()->json('id');
        $etiqueta = $this->getJson(route('chat.conversaciones'))->assertOk()->assertJsonCount(1)->headers->get('ETag');
        $this->actingAs($padre)->withSession($this->contexto($rol, $membresia));
        $this->getJson(route('chat.historial', $id))->assertOk()->assertJsonCount(1, 'mensajes');
        $avisos = app(NotificacionesInstitucionalesService::class);
        $this->assertCount(1, $avisos->visibles($padre, true));
        DB::table('periodos_responsabilidades')->where('responsabilidad_id', $responsabilidad->id)->update(['fin' => now()]);
        $this->getJson(route('chat.historial', $id))->assertForbidden();
        $this->assertCount(0, $avisos->visibles($padre, true));
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $this->getJson(route('chat.conversaciones'), ['If-None-Match' => $etiqueta])->assertOk()->assertExactJson([]);
        $this->postJson(route('chat.enviar', $id), $envio)->assertNotFound();
        $this->postJson(route('chat.lectura', $id), ['hasta' => $mensaje] + $this->camposContexto())->assertNotFound();
        $this->assertNull(ChatMensaje::findOrFail($mensaje)->leido_at);
        $this->assertSame(1, $padre->unreadNotifications()->count());
    }

    public function test_docentes_requieren_materia_comun_del_curso_y_ciclo_habilitados(): void
    {
        [$otro, $rol, $membresia, $periodo] = $this->participante('Docente');
        $this->actingAs($this->usuario)->withSession($this->contexto());
        $curso = $this->crearCursoCiclo($this->escuela->id);
        $otroCurso = $this->crearCursoCiclo($this->escuela->id);
        $materia = \App\Models\Materias::create(['school_id' => $this->escuela->id, 'curso_id' => $curso->course_id,
            'nombre' => 'Ciencias', 'code_materia' => 'CHAT-CIENCIAS']);
        foreach ([$this->membresia, $membresia] as $participante) {
            $perfil = \App\Models\Profesors::create(['school_user_id' => $participante->id,
                'user_id' => $participante->user_id, 'school_id' => $this->escuela->id]);
            DB::table('subject_teacher')->insert(['teacher_id' => $perfil->id, 'subject_courses_id' => $materia->id]);
        }
        $datos = ['destinatario' => $periodo->id] + $this->camposContexto();
        \App\Models\AcademicYearCourseMateria::create(['academic_year_course_id' => $otroCurso->id, 'materia_id' => $materia->id]);
        $this->postJson(route('chat.crear'), $datos)->assertForbidden();
        \App\Models\AcademicYearCourseMateria::create(['academic_year_course_id' => $curso->id, 'materia_id' => $materia->id]);
        $id = $this->postJson(route('chat.crear'), $datos)->assertOk()->json('id');
        $this->postJson(route('chat.enviar', $id), ['contenido' => 'Planificación', 'envio_id' => (string) Str::uuid()] + $this->camposContexto())->assertOk();
        DB::table('academic_years')->where('id', $curso->academic_year_id)->update(['status' => 0]);
        $this->getJson(route('chat.conversaciones'))->assertOk()->assertExactJson([]);
        $this->actingAs($otro)->withSession($this->contexto($rol, $membresia));
        $this->getJson(route('chat.historial', $id))->assertNotFound();
        $this->getJson(route('chat.destinatarios'))->assertOk()->assertExactJson([]);
        $this->assertSame(1, ChatMensaje::where('conversacion_id', $id)->count());
    }
}

<?php

namespace Database\Seeders;

use App\Models\AcademicYearCourseMateria;
use App\Models\AcademicYearCourses;
use App\Models\AcademicYearCourseStudent;
use App\Models\AcademicYears;
use App\Models\Cursos;
use App\Models\Eventos;
use App\Models\Forum;
use App\Models\Materias;
use App\Models\OrientacionCursos;
use App\Models\Profesors;
use App\Models\ResponsabilidadAlumno;
use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\Students;
use App\Models\User;
use App\Services\InstitutionContextService;
use App\Services\InstitutionRoleService;
use App\Services\ResponsabilidadAlumnoService;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class Ave012QaSeeder extends Seeder
{
    private const CLAVE = 'AVE012-Ficticia!26';
    private const MARCA = 'Institución ficticia AVE-012';

    public function run(): void
    {
        if (!app()->environment('local') || DB::connection()->getDriverName() !== 'mysql'
            || DB::connection()->getDatabaseName() !== 'ave'
            || !in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)
            || DB::selectOne('SELECT DATABASE() AS base')->base !== 'ave') {
            throw new RuntimeException('AVE-012 QA requiere el entorno local y la base MySQL ave.');
        }

        $registrar = app(PermissionRegistrar::class);
        $teamAnterior = $registrar->getPermissionsTeamId();
        try {
            $datos = DB::transaction(function () use ($registrar) {
                $catalogo = Role::where('team_id', InstitutionContextService::TEAM_GLOBAL)
                    ->where('guard_name', 'web')->whereIn('name', ['Colegio', 'Docente', 'Alumno', 'Padre', 'Superadmin'])
                    ->get()->keyBy('name');
                if ($catalogo->count() !== 5) {
                    throw new RuntimeException('El catálogo global de roles está incompleto.');
                }

                $colegio = $this->cuenta('Colegio Multi', 'colegio.multi');
                $docente = $this->cuenta('Docente Multi', 'docente.multi');
                $padre = $this->cuenta('Responsable A', 'padre.a');
                $padreActivo = $this->cuenta('Responsable Activo', 'padre.activo');
                $global = $this->cuenta('Administrador Global', 'global');

                if ($global->wasRecentlyCreated) {
                    $registrar->setPermissionsTeamId(InstitutionContextService::TEAM_GLOBAL);
                    $global->assignRole($catalogo->get('Superadmin'));
                }

                $tipoEvento = DB::table('type_events')->where('name', 'administrativo')->value('id');
                if (!$tipoEvento) {
                    $tipoEvento = DB::table('type_events')->insertGetId(['name' => 'administrativo', 'code_color' => '#FF5733']);
                }

                $instituciones = [];
                foreach (['A', 'B'] as $letra) {
                    $instituciones[$letra] = $this->prepararInstitucion($letra, $colegio, $docente, $tipoEvento);
                }

                $contexto = app(InstitutionContextService::class);
                $this->prepararResponsabilidad($colegio, $padreActivo, $instituciones['A']);
                $contextosPadre = $contexto->contextosValidos($padreActivo);
                if (!$contexto->esSuperadmin($global)
                    || $contexto->contextosValidos($colegio)->count() !== 2
                    || $contexto->contextosValidos($docente)->count() !== 2
                    || $padre->memberships()->exists() || $contexto->contextosValidos($padre)->isNotEmpty()
                    || $contextosPadre->count() !== 1
                    || $contextosPadre->first()['school_id'] !== (int) $instituciones['A']['school']
                    || $contextosPadre->first()['role']->name !== 'Padre') {
                    throw new RuntimeException('Los contextos de las cuentas QA no coinciden con los previstos.');
                }

                return $instituciones;
            });
        } finally {
            $registrar->setPermissionsTeamId($teamAnterior);
        }

        foreach ($datos as $letra => $ids) {
            $this->command->info('Institución '.$letra.': '.json_encode($ids));
        }
        $this->command->info('Datos ficticios AVE-012 disponibles.');
    }

    private function prepararResponsabilidad(User $colegio, User $padre, array $institucion): void
    {
        $servicio = app(ResponsabilidadAlumnoService::class);
        $responsabilidad = ResponsabilidadAlumno::where('student_id', $institucion['alumno'])
            ->where('destinatario_id', $padre->id)->first();
        if (!$responsabilidad) {
            $contexto = app(InstitutionContextService::class);
            $activo = $contexto->contextosValidos($colegio)->firstWhere('school_id', $institucion['school']);
            $contexto->establecer($activo);
            try {
                $solicitud = Request::create('/', 'POST', [
                    'student_id' => $institucion['alumno'], 'email' => $padre->email,
                    'parentesco_declarado' => 'padre', 'context_token' => session(InstitutionContextService::SESSION_TOKEN),
                ]);
                $solicitud->setUserResolver(fn () => $colegio);
                $solicitud->attributes->set('institution_context', $activo);
                $responsabilidad = $servicio->solicitar($solicitud);
                $solicitud->replace([
                    'operacion' => 'aprobar', 'motivo' => 'Fixture QA AVE-012',
                    'operacion_id' => (string) Str::uuid(), 'version' => $servicio->version($responsabilidad),
                    'tipo_verificacion' => 'Verificación ficticia', 'referencia_interna' => 'QA-AVE012',
                    'context_token' => session(InstitutionContextService::SESSION_TOKEN),
                ]);
                $responsabilidad = $servicio->administrar($solicitud, $responsabilidad->id);

                $contexto->limpiar();
                session([InstitutionContextService::SESSION_TOKEN => bin2hex(random_bytes(32))]);
                $respuesta = Request::create('/', 'POST', ['context_token' => session(InstitutionContextService::SESSION_TOKEN)]);
                $respuesta->setUserResolver(fn () => $padre);
                $token = $servicio->preparar($respuesta, $responsabilidad->id, 'aceptar');
                $responsabilidad = $servicio->responder($respuesta, $responsabilidad->id, 'aceptar', $token);
            } finally {
                $contexto->limpiar();
            }
        }

        if (!$servicio->efectiva($responsabilidad) || $responsabilidad->parentesco_declarado !== 'padre') {
            throw new RuntimeException('La responsabilidad familiar QA no coincide con la prevista.');
        }
    }

    private function cuenta(string $nombre, string $usuario, bool $menor = false): User
    {
        $correo = $usuario.'@example.test';
        $documento = strtoupper('QA-'.$usuario);
        $cuenta = User::where('email', $correo)->first();
        if ($cuenta) {
            if ($cuenta->numero_documento !== $documento
                || $cuenta->last_name !== 'Prueba' || $cuenta->name !== $nombre
                || !Hash::check(self::CLAVE, $cuenta->password) || !$cuenta->hasVerifiedEmail()) {
                throw new RuntimeException('La cuenta '.$correo.' existe y no coincide con el fixture QA esperado.');
            }
            return $cuenta;
        }
        if (User::where('numero_documento', $documento)->exists()) {
            throw new RuntimeException('El documento de prueba ya pertenece a otra cuenta.');
        }

        $cuenta = User::create([
            'name' => $nombre, 'last_name' => 'Prueba', 'email' => $correo,
            'password' => Hash::make(self::CLAVE), 'numero_documento' => $documento,
            'tipo_documento' => 'otro', 'pais_documento' => 'AR',
            'fecha_nacimiento' => $menor ? '2014-01-01' : '1985-01-01',
        ]);
        $cuenta->forceFill(['email_verified_at' => now()])->save();
        return $cuenta;
    }

    private function vincular(User $usuario, Schools $escuela, string $rol): SchoolUser
    {
        $membresia = SchoolUser::where('user_id', $usuario->id)->where('school_id', $escuela->id)->first();
        if ($membresia) {
            return $membresia;
        }
        if (!$usuario->wasRecentlyCreated) {
            throw new RuntimeException('Falta una membresía QA de una cuenta existente; se conserva su acceso actual.');
        }

        $membresia = SchoolUser::create([
            'user_id' => $usuario->id, 'school_id' => $escuela->id, 'status' => SchoolUser::ESTADO_ACTIVA,
        ]);
        SchoolUserPeriod::crearVigencia($membresia, ['starts_at' => now()->subDay()]);
        app(InstitutionRoleService::class)->asignar($usuario, $membresia, $rol);
        return $membresia;
    }

    private function prepararInstitucion(string $letra, User $colegio, User $docente, int $tipoEvento): array
    {
        $escuela = Schools::firstOrCreate(['name' => 'AVE012 Colegio '.$letra], [
            'estado' => 'activa', 'description' => self::MARCA, 'user_id' => $colegio->id,
        ]);
        if ($escuela->description !== self::MARCA || (int) $escuela->user_id !== (int) $colegio->id || !$escuela->estaOperativa()) {
            throw new RuntimeException('La institución '.$escuela->name.' no coincide con el fixture QA activo.');
        }

        $this->vincular($colegio, $escuela, 'Colegio');
        $md = $this->vincular($docente, $escuela, 'Docente');
        $profesor = Profesors::firstOrCreate(['school_user_id' => $md->id], ['user_id' => $docente->id, 'school_id' => $escuela->id]);
        $usuario = $this->cuenta('Alumno '.$letra, 'alumno.'.strtolower($letra), true);
        $ma = $this->vincular($usuario, $escuela, 'Alumno');
        $alumno = Students::firstOrCreate(['school_user_id' => $ma->id], ['user_id' => $usuario->id, 'school_id' => $escuela->id]);

        $orientacion = OrientacionCursos::firstOrCreate(['name' => 'Orientación '.$letra, 'school_id' => $escuela->id]);
        $curso = Cursos::firstOrCreate(['name' => 'Curso '.$letra, 'school_id' => $escuela->id], [
            'level' => 'Secundaria', 'orientation' => $orientacion->id,
        ]);
        $ciclo = AcademicYears::firstOrCreate(['school_id' => $escuela->id, 'name' => 'Ciclo '.$letra], [
            'start_date' => now()->startOfYear()->toDateString(), 'end_date' => now()->endOfYear()->toDateString(), 'status' => 1,
        ]);
        $ac = AcademicYearCourses::firstOrCreate(['course_id' => $curso->id, 'academic_year_id' => $ciclo->id]);
        $materia = Materias::firstOrCreate(['school_id' => $escuela->id, 'curso_id' => $curso->id, 'code_materia' => 'QA-'.$letra], [
            'nombre' => 'Materia '.$letra,
        ]);
        AcademicYearCourseMateria::firstOrCreate(['academic_year_course_id' => $ac->id, 'materia_id' => $materia->id]);
        AcademicYearCourseStudent::firstOrCreate(['student_id' => $alumno->id, 'academic_year_course_id' => $ac->id], ['status' => 'cursando']);
        $asignacion = ['teacher_id' => $profesor->id, 'subject_courses_id' => $materia->id];
        if (!DB::table('subject_teacher')->where($asignacion)->exists()) {
            DB::table('subject_teacher')->insert($asignacion);
        }
        $foro = Forum::firstOrCreate(['school_id' => $escuela->id, 'materia_id' => $materia->id, 'title' => 'Foro '.$letra], [
            'created_by' => $colegio->id, 'is_active' => true,
        ]);
        $evento = Eventos::firstOrCreate(['school_id' => $escuela->id, 'title' => 'Evento '.$letra], [
            'user_id' => $colegio->id, 'description' => 'Evento ficticio', 'fecha' => now()->toDateString(), 'type_event' => $tipoEvento,
        ]);

        if (app(InstitutionContextService::class)->contextosValidos($usuario)->count() !== 1) {
            throw new RuntimeException('El contexto del alumno QA no coincide con el previsto.');
        }

        return ['school' => $escuela->id, 'alumno' => $alumno->id, 'docente' => $profesor->id,
            'curso' => $curso->id, 'ciclo' => $ciclo->id, 'orientacion' => $orientacion->id,
            'materia' => $materia->id, 'foro' => $foro->id, 'evento' => $evento->id];
    }
}

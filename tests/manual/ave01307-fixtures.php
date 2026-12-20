<?php

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Schools;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\Students;
use App\Models\Profesors;
use App\Models\User;
use App\Services\CicloInstitucionalService;
use App\Services\InstitutionContextService;
use App\Services\InstitutionRoleService;
use App\Services\ResponsabilidadAlumnoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

if (DB::connection()->getDatabaseName() !== 'ave') { throw new RuntimeException('Base inesperada.'); }
if (User::where('email', 'like', 'qa-ave01307-%@example.test')->exists()
    || Schools::where('name', 'like', 'QA-AVE01307%')->exists()) {
    throw new RuntimeException('Los fixtures ya existen; no se modifican ni duplican.');
}
config(['mail.default' => 'array', 'session.driver' => 'array']);
Notification::fake();

function cuentaQa(string $nombre, ?int $escuela = null): User
{
    $u = User::create(['name' => 'QA-AVE01307 '.$nombre, 'last_name' => 'Ficticio',
        'email' => 'qa-ave01307-'.$nombre.'@example.test', 'password' => bcrypt(bin2hex(random_bytes(32))),
        'numero_documento' => 'QA-AVE01307-'.strtoupper($nombre), 'tipo_documento' => 'otro', 'pais_documento' => 'AR',
        'fecha_nacimiento' => '1990-01-01', 'school_id' => $escuela]);
    $u->forceFill(['email_verified_at' => now()])->save();
    return $u;
}

function membresiaQa(User $u, Schools $e, string $rol): SchoolUser
{
    $m = SchoolUser::create(['user_id' => $u->id, 'school_id' => $e->id, 'status' => 'activa']);
    SchoolUserPeriod::crearVigencia($m, ['starts_at' => now()->subDay(), 'reason' => 'QA-AVE01307']);
    app(InstitutionRoleService::class)->asignar($u, $m, $rol, ['starts_at' => now()->subDay(), 'reason' => 'QA-AVE01307']);
    return $m;
}

function solicitudQa(User $u, array $datos, ?array $ctx = null): Request
{
    $servicio = app(InstitutionContextService::class);
    if ($ctx) { $servicio->establecer($ctx); } else {
        $servicio->limpiar(); session([InstitutionContextService::SESSION_TOKEN => bin2hex(random_bytes(32))]);
    }
    $r = Request::create('/', 'POST', $datos + ['context_token' => session(InstitutionContextService::SESSION_TOKEN)]);
    $r->setUserResolver(function () use ($u) { return $u; });
    $r->setLaravelSession(app('session')->driver());
    if ($ctx) { $r->attributes->set('institution_context', $ctx); }
    app()->instance('request', $r);
    auth()->setUser($u);
    return $r;
}

$registros = DB::transaction(function () {
    $super = cuentaQa('superadmin');
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(0);
    $super->assignRole(Role::where('team_id', 0)->where('name', 'Superadmin')->sole());
    $responsable = cuentaQa('responsable');
    $resultado = ['superadmin' => $super->id, 'responsable' => $responsable->id];
    foreach (['a', 'b'] as $letra) {
        $e = app(CicloInstitucionalService::class)->crear(solicitudQa($super, [
            'name_school' => 'QA-AVE01307 Institución '.strtoupper($letra), 'description' => 'QA-AVE01307 datos ficticios persistentes',
        ]));
        // El armado del fixture requiere vínculos iniciales antes de probar las transiciones.
        $e->update(['estado' => 'activa']);
        $admin = cuentaQa('admin-'.$letra, $e->id);
        $m = membresiaQa($admin, $e, 'Colegio');
        $rol = $m->rolePeriods()->with('role')->sole()->role;
        $rol->givePermissionTo([CicloInstitucionalService::PERMISO_ADMINISTRAR, ResponsabilidadAlumnoService::PERMISO]);
        $alumno = cuentaQa('adulto-'.$letra, $e->id);
        $ma = membresiaQa($alumno, $e, 'Alumno');
        $perfil = Students::create(['user_id' => $alumno->id, 'school_id' => $e->id, 'school_user_id' => $ma->id]);
        $docente = cuentaQa('docente-'.$letra, $e->id);
        $md = membresiaQa($docente, $e, 'Docente');
        $profesor = Profesors::create(['user_id' => $docente->id, 'school_id' => $e->id, 'school_user_id' => $md->id]);
        $orientacion = DB::table('orientacion_cursos')->insertGetId(['school_id' => $e->id, 'name' => 'QA-AVE01307 '.$letra]);
        $curso = DB::table('cursos')->insertGetId(['school_id' => $e->id, 'name' => 'QA-AVE01307 '.$letra, 'level' => 'QA', 'orientation' => $orientacion]);
        $ciclo = DB::table('academic_years')->insertGetId(['school_id' => $e->id, 'name' => 'QA-AVE01307 '.$letra,
            'start_date' => '2026-03-01', 'end_date' => '2026-12-31', 'status' => 1]);
        $cursoCiclo = DB::table('academic_year_courses')->insertGetId(['course_id' => $curso, 'academic_year_id' => $ciclo]);
        $perfil->inscripciones()->create(['academic_year_course_id' => $cursoCiclo, 'status' => 'cursando']);
        $materia = DB::table('materias')->insertGetId(['school_id' => $e->id, 'curso_id' => $curso, 'code_materia' => 'QA-AVE01307', 'nombre' => 'QA-AVE01307 Materia '.$letra]);
        DB::table('subject_academic_courses')->insert(['academic_year_course_id' => $cursoCiclo, 'materia_id' => $materia]);
        DB::table('subject_teacher')->insert(['teacher_id' => $profesor->id, 'subject_courses_id' => $materia]);
        $ctx = app(InstitutionContextService::class)->contextosValidos($admin)->firstWhere('role_id', $rol->id);
        $servicio = app(ResponsabilidadAlumnoService::class);
        $r = $servicio->solicitar(solicitudQa($admin, ['student_id' => $perfil->id,
            'email' => $responsable->email, 'parentesco_declarado' => 'sin_parentesco'], $ctx));
        $servicio->administrar(solicitudQa($admin, ['operacion' => 'aprobar', 'motivo' => 'QA-AVE01307 revisión ficticia',
            'operacion_id' => (string) Str::uuid(), 'version' => $servicio->version($r),
            'tipo_verificacion' => 'QA-AVE01307 prueba', 'referencia_interna' => 'QA-AVE01307'], $ctx), $r->id);
        foreach ([[$responsable, 'aceptar'], [$alumno, 'consentir']] as [$titular, $accion]) {
            $req = solicitudQa($titular, []);
            $token = $servicio->preparar($req, $r->id, $accion);
            $servicio->responder($req, $r->id, $accion, $token);
        }
        if ($letra === 'b') {
            app(CicloInstitucionalService::class)->cambiarEstado(solicitudQa($super, ['operacion' => 'suspender',
                'motivo' => 'QA-AVE01307 retiro con institución suspendida', 'version' => $e->fresh()->version_institucional,
                'operacion_id' => (string) Str::uuid(), 'confirmar' => 1]), $e->id);
        }
        $resultado[$letra] = ['institucion' => $e->id, 'admin' => $admin->id, 'adulto' => $alumno->id,
            'alumno' => $perfil->id, 'docente' => $profesor->id, 'usuario_docente' => $docente->id,
            'curso' => $curso, 'ciclo' => $ciclo, 'curso_ciclo' => $cursoCiclo, 'materia' => $materia, 'responsabilidad' => $r->id];
    }
    return $resultado;
});
file_put_contents(storage_path('app/private/QA-AVE01307-fixtures.json'), json_encode($registros, JSON_PRETTY_PRINT));
echo json_encode($registros, JSON_PRETTY_PRINT).PHP_EOL;

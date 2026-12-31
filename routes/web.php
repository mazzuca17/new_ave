<?php

use App\Http\Controllers\Admin\SchoolsController as AdminSchoolsController;
use App\Http\Controllers\AlumnosController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\Schools\HomeController as SchoolsHomeController;
use App\Http\Controllers\Schools\EventsController;
use App\Http\Controllers\Schools\CoursesController;
use App\Http\Controllers\Schools\ProfesoresController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\HomeController as Home;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ForumController;
use App\Http\Controllers\School\OrientacionCursosController;
use App\Http\Controllers\Schools\AcademicPeriodsController;
use App\Http\Controllers\Schools\AlumnosController as SchoolsAlumnosController;
use App\Http\Controllers\Schools\CiclosLectivosController;
use App\Http\Controllers\InstitutionContextController;
use App\Http\Controllers\InvitacionInstitucionalController;
use App\Http\Controllers\Schools\EducationalLevelController;
use App\Http\Controllers\Schools\GradingSchemeController;
use App\Http\Controllers\Schools\MateriasController;
use App\Http\Controllers\Teachers\HomeController;

Route::get('/', [Home::class, 'index'])->name('home');


Auth::routes(['verify' => true]);

Route::middleware('auth')->group(function () {
    Route::get('designaciones', [\App\Http\Controllers\DesignacionAdministrativaController::class, 'index'])->name('designaciones.index');
    Route::post('designaciones/{id}/preparar', [\App\Http\Controllers\DesignacionAdministrativaController::class, 'preparar'])
        ->whereUuid('id')->middleware('throttle:30,1,designaciones-titular')->name('designaciones.preparar');
    Route::post('designaciones/{id}/aceptar', [\App\Http\Controllers\DesignacionAdministrativaController::class, 'aceptar'])
        ->whereUuid('id')->middleware('throttle:30,1,designaciones-titular')->name('designaciones.aceptar');
    Route::get('responsabilidades', [\App\Http\Controllers\ResponsabilidadAlumnoController::class, 'index'])->name('responsabilidades.index');
    Route::get('responsabilidades/{id}', [\App\Http\Controllers\ResponsabilidadAlumnoController::class, 'show'])->whereUuid('id')->name('responsabilidades.show');
    Route::post('responsabilidades/{id}/preparar', [\App\Http\Controllers\ResponsabilidadAlumnoController::class, 'preparar'])
        ->whereUuid('id')->middleware('throttle:30,1,responsabilidades-titular')->name('responsabilidades.preparar');
    Route::post('responsabilidades/{id}/responder', [\App\Http\Controllers\ResponsabilidadAlumnoController::class, 'responder'])
        ->whereUuid('id')->middleware('throttle:30,1,responsabilidades-titular')->name('responsabilidades.responder');
    Route::get('/invitaciones', [InvitacionInstitucionalController::class, 'index'])->name('invitaciones.index');
    Route::get('/invitaciones/{id}', [InvitacionInstitucionalController::class, 'show'])->whereUuid('id')->name('invitaciones.show');
    Route::post('/invitaciones/{id}/preparar', [InvitacionInstitucionalController::class, 'preparar'])->whereUuid('id')
        ->middleware('throttle:30,1,invitaciones-titular')->name('invitaciones.preparar');
    Route::post('/invitaciones/{id}/aceptar', [InvitacionInstitucionalController::class, 'aceptar'])->whereUuid('id')
        ->middleware('throttle:30,1,invitaciones-titular')->name('invitaciones.aceptar');
    Route::get('/contexto', [InstitutionContextController::class, 'index'])->name('institution.context.index');
    Route::post('/contexto/cambiar', [InstitutionContextController::class, 'switch'])->name('institution.context.switch');
});



// Rutas con autenticación y roles
Route::get('familia/alumnos/{id}/autorizacion', [\App\Http\Controllers\ResponsabilidadAlumnoController::class, 'alumno'])
    ->whereNumber('id')->middleware(['auth', 'institution', 'context:responsabilidades', 'role:Padre'])->name('padres.alumnos.autorizacion');

Route::middleware(['auth', 'institution', 'context'])->group(function () {
    Route::get('calificaciones', [\App\Http\Controllers\ConsultasCalificacionesController::class, 'index'])
        ->middleware('role:Colegio|Docente|Alumno|Padre')->name('consultas.calificaciones');
    Route::post('calificaciones', [\App\Http\Controllers\ConsultasCalificacionesController::class, 'publicar'])
        ->middleware(['role:Colegio', 'can:administrar institución'])->name('consultas.publicar');

    Route::prefix('chat')->as('chat.')->group(function () {
        $controlador = \App\Http\Controllers\ChatInstitucionalController::class;
        Route::get('', [$controlador, 'index'])->name('index');
        Route::get('conversaciones', [$controlador, 'conversaciones'])->name('conversaciones');
        Route::get('destinatarios', [$controlador, 'destinatarios'])->name('destinatarios');
        Route::post('conversaciones', [$controlador, 'crear'])->middleware('throttle:30,1,chat-crear')->name('crear');
        Route::get('{id}/mensajes', [$controlador, 'historial'])->whereNumber('id')->name('historial');
        Route::post('{id}/mensajes', [$controlador, 'enviar'])->whereNumber('id')->middleware('throttle:60,1,chat-enviar')->name('enviar');
        Route::post('{id}/lectura', [$controlador, 'lectura'])->whereNumber('id')->name('lectura');
        Route::get('{id}/adjuntos/{adjunto}', [$controlador, 'adjunto'])->whereNumber('id')->whereNumber('adjunto')->name('adjunto');
    });

    Route::prefix('comunicados')->as('comunicados.')->group(function () {
        $controlador = \App\Http\Controllers\ComunicadoController::class;
        Route::get('', [$controlador, 'index'])->name('index');
        Route::get('crear', [$controlador, 'crear'])->name('create');
        Route::post('', [$controlador, 'guardar'])->name('store');
        Route::get('{id}', [$controlador, 'show'])->whereNumber('id')->name('show');
        Route::get('{id}/editar', [$controlador, 'crear'])->whereNumber('id')->name('edit');
        Route::put('{id}', [$controlador, 'guardar'])->whereNumber('id')->name('update');
        Route::patch('{id}/archivar', [$controlador, 'archivar'])->whereNumber('id')->name('archive');
        Route::delete('{id}/borrador', [$controlador, 'descartar'])->whereNumber('id')->name('discard');
        Route::post('{id}/comentarios', [$controlador, 'comentar'])->whereNumber('id')->name('comment');
        Route::get('{id}/adjuntos/{adjunto}', [$controlador, 'adjunto'])->whereNumber('id')->whereNumber('adjunto')->name('attachment');
    });

    Route::get('adjuntos/{tipo}/{id}', [\App\Http\Controllers\AdjuntoInstitucionalController::class, 'descargar'])
        ->where('tipo', 'mensaje|foro')->whereNumber('id')->name('adjuntos.descargar');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/leida', [NotificationController::class, 'marcarLeida'])
        ->whereUuid('id')->name('notifications.read');

    Route::get('school/materias/{id_materia}', [MateriasController::class, 'showDetail'])
        ->whereNumber('id_materia')->middleware('role:Colegio|Docente|Alumno')->name('school.materias.details');

    Route::prefix('foros')->as('forums.')->group(function () {
        Route::get('', [ForumController::class, 'index'])->name('index');
        Route::get('{forum}', [ForumController::class, 'show'])->name('show');
        Route::post('{forum}/mensajes', [ForumController::class, 'storeMessage'])->name('messages.store');
        Route::post('{forum}/mensajes/{message}/comentarios', [ForumController::class, 'storeComment'])->name('comments.store');

        Route::middleware('role:Colegio|Docente')->group(function () {
            Route::get('crear/nuevo', [ForumController::class, 'create'])->name('create');
            Route::post('', [ForumController::class, 'store'])->name('store');
            Route::get('{forum}/editar', [ForumController::class, 'edit'])->name('edit');
            Route::put('{forum}', [ForumController::class, 'update'])->name('update');
            Route::patch('{forum}/estado', [ForumController::class, 'toggleStatus'])->name('toggle_status');
        });
    });

    Route::group(['prefix' => 'mensajes', 'as' => 'mensajes.'], function () {
        Route::get('', [EmailController::class, 'index'])->name('index'); // Lista de mensajes
        Route::get('crear', [EmailController::class, 'create'])->name('create'); // Crear mensaje
        Route::post('enviar', [EmailController::class, 'send'])->name('send'); // Enviar mensaje
        Route::get('borradores', [EmailController::class, 'drafts'])->name('drafts');
        Route::post('borradores', [EmailController::class, 'saveDraft'])->name('save_draft');
        Route::get('borradores/{id}', [EmailController::class, 'edit'])->whereNumber('id')->name('edit');
        Route::delete('borradores/{id}', [EmailController::class, 'discardDraft'])->whereNumber('id')->name('discard_draft');
        Route::get('{id}/reenviar', [EmailController::class, 'forward'])->whereNumber('id')->name('forward');
        Route::patch('{id}/lectura', [EmailController::class, 'read'])->whereNumber('id')->name('read');
        Route::get('enviados', [EmailController::class, 'sent'])->name('enviados'); // 🔄 Mover aquí
        Route::post('{id}/reply', [EmailController::class, 'reply'])->name('reply');
        Route::get('{id_mensaje}', [EmailController::class, 'show'])->name('show'); // Ver mensaje
        Route::get('enviados/{id_mensaje}', [EmailController::class, 'show_sent'])->name('show_sent'); // Ver mensaje

        Route::delete('{id_mensaje}', [EmailController::class, 'destroy'])->name('destroy'); // Eliminar mensaje
    });


    // Rutas para Superadmin
    Route::middleware('role:Superadmin')->group(function () {
        Route::namespace('Admin')->prefix('admin')->as('admin.')->group(function () {
            Route::prefix('schools')->as('schools.')->group(function () {
                Route::get('create', [AdminSchoolsController::class, 'create'])->name('create');
                Route::post('store', [AdminSchoolsController::class, 'store'])->name('store');
                Route::post('destroy', [AdminSchoolsController::class, 'destroy'])->name('destroy');
                Route::get('edit/{id}', [AdminSchoolsController::class, 'edit'])->name('edit');
                Route::post('update', [AdminSchoolsController::class, 'update'])->name('update');
                Route::post('{id}/designar', [AdminSchoolsController::class, 'designar'])->whereNumber('id')->name('designar');
                Route::post('designaciones/{id}/revocar', [AdminSchoolsController::class, 'revocarDesignacion'])->whereUuid('id')->name('revocar_designacion');
                Route::post('{id}/administradores/{membresia}/retirar', [AdminSchoolsController::class, 'retirarAdministrador'])
                    ->whereNumber('id')->whereNumber('membresia')->name('retirar_administrador');
                Route::post('{id}/recuperar-permiso', [AdminSchoolsController::class, 'recuperarPermiso'])->whereNumber('id')->name('recuperar_permiso');
            });

            Route::get('dashboard', 'HomeController@adminView')->name('dashboard');
        });
    });

    // Rutas para Colegio
    Route::middleware('role:Colegio')->namespace('Schools')->prefix('school')->as('school.')->group(function () {
        Route::middleware('can:gestionar responsabilidades de alumnos')->group(function () {
            Route::get('responsabilidades', [\App\Http\Controllers\ResponsabilidadAlumnoController::class, 'administrar'])->name('responsabilidades.index');
            Route::post('responsabilidades', [\App\Http\Controllers\ResponsabilidadAlumnoController::class, 'solicitar'])
                ->middleware('throttle:30,1,responsabilidades-solicitar')->name('responsabilidades.solicitar');
            Route::get('responsabilidades/{id}', [\App\Http\Controllers\ResponsabilidadAlumnoController::class, 'detalleInstitucional'])->whereUuid('id')->name('responsabilidades.show');
            Route::post('responsabilidades/{id}', [\App\Http\Controllers\ResponsabilidadAlumnoController::class, 'operar'])->whereUuid('id')->name('responsabilidades.operar');
        });
        Route::middleware('can:gestionar vigencia de perfiles')->group(function () {
            Route::get('perfiles/{tipo}/{id}/vigencia', [\App\Http\Controllers\VigenciaPerfilController::class, 'show'])
                ->where('tipo', 'alumno|docente')->whereNumber('id')->name('perfiles.vigencia.show');
            Route::post('perfiles/{tipo}/{id}/vigencia', [\App\Http\Controllers\VigenciaPerfilController::class, 'store'])
                ->where('tipo', 'alumno|docente')->whereNumber('id')->name('perfiles.vigencia.store');
        });
        Route::middleware('can:invitar perfiles institucionales')->group(function () {
            Route::get('invitaciones', [InvitacionInstitucionalController::class, 'administrar'])->name('invitaciones.index');
            Route::post('invitaciones', [InvitacionInstitucionalController::class, 'solicitar'])->middleware('throttle:30,1,invitaciones-solicitar')->name('invitaciones.store');
            Route::post('invitaciones/{id}/revocar', [InvitacionInstitucionalController::class, 'revocar'])->whereUuid('id')->name('invitaciones.revocar');
        });
        Route::prefix('ciclos')->as('ciclos.')->group(function () {
            Route::get('', [CiclosLectivosController::class, 'index'])->name('dashboard');
            Route::get('create', [CiclosLectivosController::class, 'create'])->name('create');
            Route::post('store', [CiclosLectivosController::class, 'store'])->name('store');
            Route::get('data', [CiclosLectivosController::class, 'getData'])->name('data');
        });

        Route::get('dashboard', [SchoolsHomeController::class, 'index'])->name('dashboard');

        // Eventos
        Route::prefix('eventos')->as('events.')->group(function () {
            Route::get('create', [EventsController::class, 'create'])->name('create');
            Route::post('store', [EventsController::class, 'store'])->name('store');
            Route::get('edit/{event_id}', [EventsController::class, 'edit'])->name('edit');
            Route::post('update', [EventsController::class, 'update'])->name('update');
            Route::get('list', [EventsController::class, 'viewAll'])->name('view');
            Route::put('update-event/{event_id}', [EventsController::class, 'updateEventByID'])->name('update_by_id');
            Route::delete('delete-event/{event_id}', [EventsController::class, 'deleteEventByID'])->name('delete_by_id');
        });

        // Materias
        Route::prefix('materias')->as('materias.')->group(function () {
            Route::get('', [MateriasController::class, 'index'])->name('index');
            Route::get('data', [MateriasController::class, 'getData'])->name('data');
            Route::get('create', [MateriasController::class, 'create'])->name('create');
            Route::post('store', [MateriasController::class, 'store'])->name('store');
            Route::get('edit/{id_materia}', [MateriasController::class, 'showFormEdit'])->name('edit');
            Route::post('save_edit', [MateriasController::class, 'saveEdit'])->name('save_edit');
            // perfil de la materia, detalle del mismo

        });

        // Cursos
        Route::prefix('courses')->as('courses.')->group(function () {
            Route::get('', [CoursesController::class, 'index'])->name('index');
            Route::get('data', [CoursesController::class, 'getData'])->name('data');
            Route::get('new', [CoursesController::class, 'showFormNew'])->name('new');
            Route::post('create', [CoursesController::class, 'saveNewCourse'])->name('create');
            Route::get('edit/{id_curso}', [CoursesController::class, 'showFormEdit'])->name('edit');
            Route::post('save_edit', [CoursesController::class, 'saveEdit'])->name('save_edit');
            Route::delete('delete/{id}', [CoursesController::class, 'destroy'])->name('school.courses.destroy');

            // ORIENTACIONES - MODALIDADES
            Route::prefix('orientation')->as('orientation.')->group(function () {
                Route::get('', [OrientacionCursosController::class, 'index'])->name('index');
                Route::get('getData', [OrientacionCursosController::class, 'getData'])->name('data');

                Route::get('new', [OrientacionCursosController::class, 'create'])->name('create');
                Route::post('store', [OrientacionCursosController::class, 'store'])->name('store');
                Route::get('edit/{id}', [OrientacionCursosController::class, 'showEditForm'])->name('edit');
                Route::post('save_edit', [OrientacionCursosController::class, 'saveEdit'])->name('save_edit');
            });



            Route::get('{id}/dashboard', [CoursesController::class, 'viewDashboard'])->name('dashboard');
            Route::get('{id}/materias', [CoursesController::class, 'viewMaterias'])->name('list_materias');
            Route::get('{id}/alumnos', [CoursesController::class, 'viewStudents'])->name('list_students');
            Route::get('{id}/eventos', [CoursesController::class, 'viewEventosById'])->name('list_eventos');
        });

        Route::group(['prefix' => 'alumnos', 'as' => 'alumnos.'], function () {
            Route::get('', [SchoolsAlumnosController::class, 'index'])->name('index');
            Route::get('data', [SchoolsAlumnosController::class, 'getData'])->name('data');
            Route::get('new', [SchoolsAlumnosController::class, 'showFormNew'])->name('new');
            Route::post('create', [SchoolsAlumnosController::class, 'store'])->middleware('throttle:30,1,invitaciones-solicitar')->name('create');
            Route::get('edit/{id_alumno}', [SchoolsAlumnosController::class, 'showFormEdit'])->name('edit');
            Route::post('save_edit', [SchoolsAlumnosController::class, 'saveEdit'])->name('save_edit');
            Route::delete('delete/{id}', [SchoolsAlumnosController::class, 'destroy'])->name('destroy');
            Route::get('{id_alumno}', [SchoolsAlumnosController::class, 'showProfile'])->name('profile');
        });


        Route::get('api/cursos', [EventsController::class, 'getCursos']);
        Route::get('api/materias', [EventsController::class, 'getMaterias']);
        Route::get('api/eventos/{id_event}', [EventsController::class, 'getEventByID']);


        // DOCENTES
        Route::group(['prefix' => 'docentes', 'as' => 'docentes.'], function () {
            Route::get('', [ProfesoresController::class, 'index'])->name('index');
            Route::get('data', [ProfesoresController::class, 'getData'])->name('data');
            Route::delete('delete/{id}', [ProfesoresController::class, 'destroy'])->name('destroy');

            Route::get('new', [ProfesoresController::class, 'showFormNew'])->name('new');
            Route::post('create', [ProfesoresController::class, 'saveNewDocente'])->middleware('throttle:30,1,invitaciones-solicitar')->name('create');
            Route::get('edit/{id_profesor}', [ProfesoresController::class, 'showFormEdit'])->name('edit');
            Route::post('update', [ProfesoresController::class, 'saveEdit'])->name('update');
            Route::get('{id_profesor}', [ProfesoresController::class, 'showProfile'])->name('profile');
        });

        // Rutas de mensajería
        Route::group(['prefix' => 'educational-level', 'as' => 'educational_level.'], function () {
            Route::get('', [EducationalLevelController::class, 'index'])->name('index');
            Route::get('create', [EducationalLevelController::class, 'create'])->name('create');
            Route::post('save', [EducationalLevelController::class, 'store'])->name('store');
            Route::get('{educational_level}/edit', [EducationalLevelController::class, 'edit'])->name('edit');
            Route::post('update', [EducationalLevelController::class, 'update'])->name('update');
            Route::post('change_status', [EducationalLevelController::class, 'updateStatusLevel'])->name('update_status');
            Route::post('destroy', [EducationalLevelController::class, 'destroy'])->name('destroy');
        });

        // Rutas de esquemas de calificación
        Route::group(['prefix' => 'grading_schemes', 'middleware' => 'can:administrar institución', 'as' => 'grading_schemes.'], function () {
            Route::get('', [GradingSchemeController::class, 'index'])->name('index');
            Route::get('create', [GradingSchemeController::class, 'create'])->name('create');
            Route::post('{evaluacion}/regularizar', [GradingSchemeController::class, 'regularizar'])
                ->whereNumber('evaluacion')->name('regularizar');
            Route::post('', [GradingSchemeController::class, 'store'])->name('store');
            Route::get('{grading_scheme}', [GradingSchemeController::class, 'show'])->whereNumber('grading_scheme')->name('show');
            Route::get('{grading_scheme}/edit', [GradingSchemeController::class, 'edit'])->name('edit');
            Route::put('{grading_scheme}', [GradingSchemeController::class, 'update'])->name('update');
            Route::delete('{grading_scheme}', [GradingSchemeController::class, 'destroy'])->name('destroy');
            Route::patch('{grading_scheme}/reactivar', [GradingSchemeController::class, 'reactivar'])->whereNumber('grading_scheme')->name('reactivar');
        });


        //Rutas de períodos académicos
        Route::prefix('anuales')->as('anuales.')->middleware('can:administrar institución')->group(function () {
            $controlador = \App\Http\Controllers\Schools\ResultadosAnualesController::class;
            Route::get('/', [$controlador, 'index'])->name('index');
            Route::get('exportar', [$controlador, 'exportar'])->name('exportar');
            Route::post('recuperar', [$controlador, 'recuperar'])->name('recuperar');
            Route::post('determinar', [$controlador, 'determinar'])->name('determinar');
            Route::post('cierre', [$controlador, 'cierre'])->name('cierre');
            Route::post('configurar', [$controlador, 'configurar'])->name('configurar');
            Route::post('reapertura', [$controlador, 'reapertura'])->name('reapertura');
        });
        Route::group(['prefix' => 'cierres', 'middleware' => 'can:administrar institución', 'as' => 'cierres.'], function () {
            Route::get('/', [\App\Http\Controllers\Schools\CierresCalificacionesController::class, 'index'])->name('index');
            Route::get('exportar', [\App\Http\Controllers\Schools\CierresCalificacionesController::class, 'exportar'])->name('exportar');
            Route::post('configurar', [\App\Http\Controllers\Schools\CierresCalificacionesController::class, 'configurar'])->name('configurar');
            Route::post('general', [\App\Http\Controllers\Schools\CierresCalificacionesController::class, 'general'])->name('general');
            Route::post('resolver', [\App\Http\Controllers\Schools\CierresCalificacionesController::class, 'resolver'])->name('resolver');
            Route::post('reapertura', [\App\Http\Controllers\Schools\CierresCalificacionesController::class, 'reapertura'])->name('reapertura');
        });

        Route::group(['prefix' => 'academic-periods', 'middleware' => 'can:administrar institución', 'as' => 'academic_periods.'], function () {
            Route::get('', [AcademicPeriodsController::class, 'index'])->name('index');
            Route::post('', [AcademicPeriodsController::class, 'store'])->name('store');
            Route::put('{periodo}', [AcademicPeriodsController::class, 'update'])->whereNumber('periodo')->name('update');
        });
    });

    Route::middleware('role:Docente')->namespace('Docente')->prefix('docente')->as('docente.')->group(function () {
        Route::get('evaluaciones-online', [\App\Http\Controllers\Docente\EvaluacionesOnlineController::class, 'index'])->name('evaluaciones-online.index');
        Route::post('evaluaciones-online', [\App\Http\Controllers\Docente\EvaluacionesOnlineController::class, 'guardar'])->name('evaluaciones-online.guardar');
        Route::post('evaluaciones-online/{id}/estado', [\App\Http\Controllers\Docente\EvaluacionesOnlineController::class, 'estado'])->whereNumber('id')->name('evaluaciones-online.estado');
        Route::get('dashboard', [HomeController::class, 'index'])->name('dashboard');
        Route::prefix('anuales')->as('anuales.')->group(function () {
            $controlador = \App\Http\Controllers\Schools\ResultadosAnualesController::class;
            Route::get('/', [$controlador, 'index'])->name('index');
            Route::get('exportar', [$controlador, 'exportar'])->name('exportar');
            Route::post('recuperar', [$controlador, 'recuperar'])->name('recuperar');
            Route::post('determinar', [$controlador, 'determinar'])->name('determinar');
            Route::post('cierre', [$controlador, 'cierre'])->name('cierre');
        });
        Route::post('calificaciones/cierre', [\App\Http\Controllers\Schools\CierresCalificacionesController::class, 'cierre'])->name('calificaciones.cierre');
        Route::post('calificaciones/solicitud', [\App\Http\Controllers\Schools\CierresCalificacionesController::class, 'solicitud'])->name('calificaciones.solicitud');
        Route::get('calificaciones', [\App\Http\Controllers\Docente\CalificacionesController::class, 'index'])->name('calificaciones.index');
        Route::get('calificaciones/exportar', [\App\Http\Controllers\Docente\CalificacionesController::class, 'exportar'])->name('calificaciones.exportar');
        Route::post('calificaciones/importar', [\App\Http\Controllers\Docente\CalificacionesController::class, 'importar'])->name('calificaciones.importar');
        Route::post('calificaciones/evaluaciones', [\App\Http\Controllers\Docente\CalificacionesController::class, 'evaluacion'])->name('calificaciones.evaluaciones');
        Route::post('calificaciones/previsualizar', [\App\Http\Controllers\Docente\CalificacionesController::class, 'previsualizar'])->name('calificaciones.previsualizar');
        Route::post('calificaciones', [\App\Http\Controllers\Docente\CalificacionesController::class, 'guardar'])->name('calificaciones.guardar');
    });


    Route::middleware('role:Padre')->namespace('Padres')->prefix('padres')->as('padres.')->group(function () {
        Route::get('dashboard', static function () {
            abort(403, 'El dashboard del rol Padre aún no está disponible.');
        })->name('dashboard');
    });
});

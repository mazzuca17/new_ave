<?php

namespace App\Http\Controllers\Schools;

use App\Http\Controllers\Controller;
use App\Models\Alumnos;
use App\Models\AcademicYearCourses;
use App\Models\Cursos;
use App\Models\Students;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\User;
use App\Services\InstitutionRoleService;
use App\Services\IdentidadPersonalService;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class AlumnosController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        return view('school.alumnos.index');
    }

    public function getData()
    {
        $curso = request('curso_id');
        if ($curso !== null) {
            request()->validate(['curso_id' => 'required|integer']);
            Cursos::consistentes()->where('school_id', $this->institucionActiva()->id)->findOrFail($curso);
        }
        $students = $this->alumnosDeInstitucion();
        if ($curso !== null) {
            $students->whereHas('inscripciones.academicYearCourse', function ($pareja) use ($curso) { $pareja->where('academic_year_courses.course_id', $curso); });
        }

        config(['datatables.error' => 'No se pudo cargar el listado de alumnos.']);

        return DataTables::of($students->select('students.*'))
            ->addColumn('name', function ($student) {
                return $student->user->name;
            })
            ->addColumn('last_name', function ($student) {
                return $student->user->last_name;
            })
            ->addColumn('inscripciones', function ($student) {
                return $student->inscripciones->map(function ($inscripcion) {
                    return optional($inscripcion->academicYearCourse->Cursos)->name.' — '
                        .optional($inscripcion->academicYearCourse->AcademicYear)->name.': '.ucfirst($inscripcion->status);
                })->implode(' | ');
            })
            ->addColumn('actions', function ($student) {
                return '
                <a href="' . route('school.alumnos.profile', $student->id) . '" class="btn btn-info btn-sm">
                    <i class="fas fa-eye"></i> Ver Perfil
                </a>
                <a href="' . route('school.alumnos.edit', $student->id) . '" class="btn btn-warning btn-sm">
                    <i class="fas fa-edit"></i> Editar
                </a>
                <a class="btn btn-secondary btn-sm" href="' . route('school.perfiles.vigencia.show', ['alumno', $student->id]) . '">Gestionar vigencia</a>
            ';
            })
            ->rawColumns(['actions'])
            ->make(true);
    }

    public function showFormNew(HttpRequest $request)
    {
        $schoolId = $request->attributes->get('institution_context')['school_id'];
        $cursos = AcademicYearCourses::with(['Cursos', 'AcademicYear'])
            ->whereHas('Cursos', function ($query) use ($schoolId) {
                $query->where('school_id', $schoolId);
            })
            ->whereHas('AcademicYear', function ($query) use ($schoolId) {
                $query->where('school_id', $schoolId);
            })->get();

        return view('school.alumnos.create', compact('cursos'));
    }

    public function store(HttpRequest $request)
    {
        $request->validate(['tipo_alta' => 'sometimes|in:nueva,existente']);
        if ($request->input('tipo_alta') === 'existente') {
            return app(\App\Http\Controllers\InvitacionInstitucionalController::class)->solicitarPerfil($request, 'Alumno');
        }
        $identidad = app(IdentidadPersonalService::class);
        $identidad->prepararDocumento($request);
        // Validación de los datos
        $validated = $request->validate(array_merge([
            'last_name' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'fecha_nacimiento' => 'nullable|date',
            'genero' => 'nullable|string|in:masculino,femenino,otro',
            'direccion' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:20',
            'nacionalidad' => 'nullable|string|max:50',
            'academic_year_course_id' => 'required|integer',
            'curso_id' => 'prohibited',
            'condition' => 'prohibited',
            'estado_matricula' => 'prohibited',
            'anio_ingreso' => 'nullable|integer|between:1901,2155',
            'image_profile' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'nombre_tutor' => 'nullable|string|max:255',
            'telefono_tutor' => 'nullable|string|max:20',
            'alergias' => 'nullable|string|max:500',
            'seguro_medico' => 'nullable|string|max:255',
            'contacto_emergencia' => 'nullable|string|max:20',
        ], $identidad->reglasDocumento()), ['email.unique' => 'No se pudo completar el alta con los datos informados. Podés solicitar una vinculación con aceptación del titular.']);

        $schoolId = $request->attributes->get('institution_context')['school_id'];
        DB::transaction(function () use ($request, $validated, $schoolId, $identidad) {
        $cursoCiclo = AcademicYearCourses::whereHas('Cursos', function ($query) use ($schoolId) {
            $query->where('school_id', $schoolId);
        })->whereHas('AcademicYear', function ($query) use ($schoolId) {
            $query->where('school_id', $schoolId);
        })->lockForUpdate()->find($validated['academic_year_course_id']);

        if (!$cursoCiclo) {
            throw ValidationException::withMessages([
                'academic_year_course_id' => 'El curso y ciclo lectivo seleccionados no pertenecen a la institución activa.',
            ]);
        }

        $user = $identidad->crearUsuario(array_merge([
            'name'       => $validated['name'],
            'last_name'  => $validated['last_name'],
            'email'      => $validated['email'],
            'password'   => bcrypt(bin2hex(random_bytes(32))),
            'school_id'  => $schoolId,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now()
        ], $identidad->datosGlobales($validated)));

        $membership = SchoolUser::create([
            'user_id' => $user->id,
            'school_id' => $schoolId,
            'status' => SchoolUser::ESTADO_ACTIVA,
        ]);
        SchoolUserPeriod::crearVigencia($membership, [
            'status' => SchoolUserPeriod::ESTADO_ACTIVA,
            'starts_at' => now(),
            'reason' => 'Alta de alumno',
        ]);
            app(InstitutionRoleService::class)->asignar($user, $membership, 'Alumno');

        // Subir foto de perfil si existe
        if ($request->hasFile('image_profile')) {
            $imagePath = $request->file('image_profile')->store('profile_images', 'public');
            $user->image_profile = $imagePath;
            $user->save(); // Guardar la foto de perfil en users
        }

        // Creación del nuevo alumno
        $student = new Students();
        $student->school_user_id   = $membership->id;
        $student->user_id          = $user->id;
        $student->school_id        = $schoolId;
        $student->anio_ingreso     = $validated['anio_ingreso'] ?? null;
        // Datos del tutor
        $student->nombre_tutor   = $validated['nombre_tutor'] ?? null;
        $student->telefono_tutor = $validated['telefono_tutor'] ?? null;

        // Información médica
        $student->alergias = $validated['alergias'] ?? null;
        $student->seguro_medico = $validated['seguro_medico'] ?? null;
        $student->contacto_emergencia = $validated['contacto_emergencia'] ?? null;

        // Guardar el alumno en la base de datos
        $student->save();

        $student->inscripciones()->create([
            'academic_year_course_id' => $cursoCiclo->id,
            'status' => 'cursando',
        ]);

        // Redirigir con un mensaje de éxito
        });

        return redirect()->route('school.alumnos.index')->with('success', 'Alumno creado con éxito');
    }


    public function showFormEdit(int $alumno_id)
    {
        $alumno = $this->alumnosDeInstitucion()->findOrFail($alumno_id);
        return view('school.alumnos.edit', compact('alumno'));
    }

    public function saveEdit(HttpRequest $request)
    {
        $request->validate(['student_id' => 'required|integer']);
        $alumno = $this->alumnosDeInstitucion()->findOrFail($request->student_id);
        app(IdentidadPersonalService::class)->protegerDatosGlobales($request, $alumno->user);
        $validated = $request->validate([
            'curso_id' => 'prohibited',
            'academic_year_course_id' => 'prohibited',
            'condition' => 'prohibited',
            'estado_matricula' => 'prohibited',
            'status' => 'prohibited',
            'anio_ingreso' => 'sometimes|nullable|integer|between:1901,2155',
            'nombre_tutor' => 'nullable|string|max:255',
            'telefono_tutor' => 'nullable|string|max:20',
            'alergias' => 'nullable|string',
            'seguro_medico' => 'nullable|string|max:255',
            'contacto_emergencia' => 'nullable|string|max:255',
        ]);
        DB::transaction(function () use ($alumno, $validated) {
            $alumno->fill($validated)->save();
        });
        return redirect()->route('school.alumnos.index')->with('success', 'Alumno actualizado correctamente.');
    }

    /**
     * destroy
     *
     * @param integer $id
     * @return void
     */
    public function destroy(int $id)
    {
        return response()->json(app(\App\Services\VigenciaPerfilService::class)->operar(request(), 'alumno', $id, 'baja'));
    }

    public function showProfile(int $user_student_id)
    {
        // Buscar el alumno por ID
        $alumno = $this->alumnosDeInstitucion()->findOrFail($user_student_id);

        // Devolver la vista con los datos del alumno
        return view('school.alumnos.profile', compact('alumno'));
    }

    private function alumnosDeInstitucion()
    {
        $schoolId = request()->attributes->get('institution_context')['school_id'] ?? null;
        abort_unless($schoolId, 403);
        return Students::with(['user', 'inscripciones.academicYearCourse.Cursos', 'inscripciones.academicYearCourse.AcademicYear'])
            ->where('students.school_id', $schoolId);
    }
}

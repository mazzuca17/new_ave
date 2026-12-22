<?php

namespace App\Http\Controllers\Schools;

use App\Http\Controllers\Controller;
use App\Models\AcademicYearCourses;
use App\Models\AcademicYearCourseStudent;
use App\Models\AcademicYears;
use App\Models\Cursos;
use App\Models\Eventos;
use App\Models\OrientacionCursos;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request as FacadesRequest;
use Illuminate\Support\Facades\Session;
use Yajra\DataTables\Facades\DataTables;

class CoursesController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * index
     *
     * @author Matías
     */
    public function index()
    {
        //Log::debug(Auth::user()->school);
        return view('school.courses.index');
    }

    public function getData(Request $request)
    {
        // Obtener el año lectivo actual
        $currentYear = AcademicYears::where('school_id', $this->institucionActiva()->id)->where('status', AcademicYears::STATUS_ACTIVE)->first();

        // Obtener cursos con orientaciones y materias
        $courses = Cursos::consistentes()->with(['OrientationCourses', 'academicYearCourses'])
            ->where('school_id', $this->institucionActiva()->id)
            ->get();

        return DataTables::of($courses)
            ->editColumn('level', function ($course) {
                return $course->level;
            })
            ->addColumn('orientation', function ($course) {
                return optional($course->OrientationCourses)->name;
            })
            ->addColumn('students_count', function ($course) use ($currentYear) {
                if (!$currentYear) return 0;

                $academicYearCourse = AcademicYearCourses::where('course_id', $course->id)
                    ->where('academic_year_id', $currentYear->id)
                    ->first();

                if (!$academicYearCourse) return 0;

                return AcademicYearCourseStudent::where('academic_year_course_id', $academicYearCourse->id)
                    ->whereHas('student', function ($alumno) use ($course) { $alumno->where('school_id', $course->school_id); })->count();
            })
            ->addColumn('materias_count', function ($course) {
                return count($course->materias);
            })

            ->addColumn('actions', function ($course) {
                return '
                    <a href="' . route('school.courses.dashboard', $course->id) . '" class="btn btn-info btn-sm">
                        <i class="fas fa-eye"></i> Ver Perfil
                    </a>
                    <a href="' . route('school.courses.edit', $course->id) . '" class="btn btn-warning btn-sm">
                        <i class="fas fa-edit"></i> Editar
                    </a>
                    <button class="btn btn-danger btn-sm delete-course" data-id="' . $course->id . '">
                        <i class="fas fa-trash-alt"></i> Eliminar
                    </button>
                ';
            })
            ->rawColumns(['actions'])
            ->make(true);
    }


    public function destroy($id)
    {
        $course = Cursos::consistentes()->where('school_id', $this->institucionActiva()->id)->lockForUpdate()->findOrFail($id);
        abort_if($course->materias()->exists() || $course->academicYearCourses()->exists() || $course->eventos()->exists(), 409, 'El curso tiene historial asociado y no puede eliminarse.');
        $course->delete();

        return response()->json(['message' => 'Curso eliminado correctamente']);
    }



    /**
     * showFormNew
     *
     * @author Matías
     */
    public function showFormNew()
    {
        // se busca la data de las orientaciones cargadas
        $orientation = OrientacionCursos::consistentes()->where('school_id', $this->institucionActiva()->id)->get();
        return view('school.courses.create', compact('orientation'));
    }

    /**
     * saveNewCourse
     *
     * @param  Request $request
     * @author Matías
     */
    public function saveNewCourse(Request $request)
    {
        $datos = $request->validate([
            'curso' => 'required|string|max:255', 'nivel' => 'required|string|max:255',
            'orientacion_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('orientacion_cursos', 'id')->where('school_id', $this->institucionActiva()->id)],
        ]);
        return DB::transaction(function () use ($datos) {
            $ciclos = AcademicYears::where('school_id', $this->institucionActiva()->id)->where('status', AcademicYears::STATUS_ACTIVE)->get();
            abort_if($ciclos->count() > 1, 409, 'Hay varios ciclos activos. Revisá la configuración institucional.');
            $curso = Cursos::create([
                'school_id' => $this->institucionActiva()->id, 'name' => $datos['curso'],
                'level' => $datos['nivel'], 'orientation' => $datos['orientacion_id'],
            ]);
            if ($ciclos->isNotEmpty()) {
                AcademicYearCourses::create(['academic_year_id' => $ciclos->first()->id, 'course_id' => $curso->id]);
            }
            return redirect()->route('school.courses.index')->with('success', 'Curso creado con éxito.');
        });
    }
    /**
     * showFormEdit
     *
     * @param integer $course_id
     * @return void
     */
    public function showFormEdit(int $course_id)
    {
        $data = Cursos::consistentes()->where('school_id', $this->institucionActiva()->id)->findOrFail($course_id);
        return view('school.courses.edit', compact('data'));
    }

    /**
     * saveEdit
     *
     * @param Request $request
     * @author Matías
     */
    public function saveEdit(Request $request)
    {
        $request->validate(['course_id' => 'required|integer', 'curso' => 'required|string|max:255', 'modalidad' => 'nullable|string|max:255', 'nivel' => 'sometimes|string|max:255']);
        $course = Cursos::consistentes()->where('school_id', $this->institucionActiva()->id)->findOrFail($request->course_id);
        try {
            // Buscar el curso

            // Verificar si el curso existe
            if (!$course) {
                Session::flash('danger', 'El curso no existe.');
                return redirect()->route('school.courses.index');
            }

            // Actualizar el curso
            $course->update([
                'name'       => $request->get('curso'),
                'level'      => $request->input('nivel', $request->input('modalidad', $course->level)),
                'updated_at' => now()
            ]);

            Session::flash('success', 'Curso editado con éxito.');
        } catch (\Exception $e) {
            Session::flash('danger', 'Hubo un problema al editar el curso.');
        }

        return redirect()->route('school.courses.index');
    }


    /**
     * viewDashboard
     *
     * @param integer $course_id
     * @author Matías
     */
    public function viewDashboard(int $course_id)
    {
        // Buscar el curso con relaciones y filtrar eventos de los próximos 7 días
        $course = Cursos::consistentes()->with([
            'materias',
            'students',
            'eventos' => function ($query) {
                $query->whereBetween('fecha', [now(), now()->addDays(7)]);
            }
        ])->where('school_id', $this->institucionActiva()->id)->findOrFail($course_id);

        // Si no existe el curso, registrar y devolver error
        if (!$course) {
            Log::error("Curso con ID {$course_id} no encontrado.");
            return response()->json(['message' => 'Curso no encontrado.'], 404);
        }

        // Registrar el curso encontrado en logs para depuración

        // Retornar la vista con el curso y los eventos filtrados
        return view('school.courses.dashboard', compact('course'));
    }

    /**
     * viewEventosById
     *
     * función encargada de retornar los eventos del curso en cuestión.
     * 
     * @param integer $course_id
     * @author Matías
     */
    public function viewEventosById(int $course_id)
    {
        $curso = Cursos::consistentes()->where('school_id', $this->institucionActiva()->id)->findOrFail($course_id);
        $eventos = Eventos::consistentes()->with('TypeEvent', 'curso', 'materia')->where('school_id', $curso->school_id)->where('curso_id', $course_id)->get();

        return view('school.eventos.listado')->with('events', $eventos)->with('curso', $curso);
    }

    public function viewMaterias(int $id)
    {
        $course = Cursos::consistentes()->where('school_id', $this->institucionActiva()->id)->findOrFail($id);
        $materias = $course->materias;
        return request()->expectsJson() ? response()->json($materias) : view('materias.index', ['cursoId' => $course->id]);
    }

    public function viewStudents(int $id)
    {
        $course = Cursos::consistentes()->where('school_id', $this->institucionActiva()->id)->findOrFail($id);
        return request()->expectsJson() ? response()->json($course->students) : view('school.alumnos.index', ['cursoId' => $course->id]);
    }
}

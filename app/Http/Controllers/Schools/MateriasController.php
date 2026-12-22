<?php

namespace App\Http\Controllers\Schools;

use App\Http\Controllers\Controller;
use App\Models\AcademicYearCourseMateria;
use App\Models\AcademicYearCourses;
use App\Models\Cursos;
use App\Models\Materias;
use App\Models\MateriasHorarios;
use App\Models\MateriasProf;
use App\Models\Profesors;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use SubjectTeacher;
use Yajra\DataTables\Facades\DataTables;

class MateriasController extends Controller
{
    public function index()
    {
        return view('materias.index');
    }

    public function getData(Request $request)
    {
        if ($request->filled('curso_id')) {
            $request->validate(['curso_id' => 'integer']);
            Cursos::consistentes()->where('school_id', $this->institucionActiva()->id)->findOrFail($request->curso_id);
        }
        $data = Materias::consistentes()->with('cursos', 'materiasprofesores.teachers.user', 'horarios')
            ->where('school_id', $this->institucionActiva()->id)
            ->when($request->filled('curso_id'), function ($consulta) use ($request) { $consulta->where('curso_id', $request->curso_id); })
            ->get();


        return DataTables::of($data)
            ->addColumn('code', function ($data) {
                return $data->id;
            })
            ->addColumn('name', function ($data) {
                return $data->nombre;
            })
            ->addColumn('course', function ($data) {
                return $data->cursos->name;
            })
            ->addColumn('orientation_course', function ($data) {
                return optional($data->cursos->orientationCourses)->name;
            })
            ->addColumn('horarios', function ($data) {
                $items = $data->horarios->map(function ($p) {
                    $start = Carbon::parse($p->start_time)->format('H:i');
                    $end = Carbon::parse($p->end_time)->format('H:i');
                    return '<li>' . MateriasHorarios::getDayWeek($p->day_of_week) . ' de ' . $start . ' a ' . $end . ' hs.</li>';
                })->join('');

                return '<ul>' . $items . '</ul>';
            })

            ->addColumn('profesores', function ($data) {
                return collect($data->materiasprofesores)->flatMap(function ($materiaProf) {
                    return collect($materiaProf['teachers'])->map(function ($teacher) {
                        return optional($teacher['user'])['last_name'] . ' ' . optional($teacher['user'])['name'];
                    });
                })->join(', ');
            })

            ->addColumn('total_horas', function ($data) {
                return collect($data->horarios)->reduce(function ($carry, $horario) {
                    $start = \Carbon\Carbon::parse($horario['start_time']);
                    $end = \Carbon\Carbon::parse($horario['end_time']);
                    return round($carry + $end->diffInMinutes($start) / 60);
                }, 0) . ' hs';
            })
            ->addColumn('actions', function ($data) {
                return '
            <a href="' . route('school.materias.details', $data->id) . '" class="btn btn-info btn-sm">
                <i class="fas fa-eye"></i> Ver Perfil
            </a>
            <a href="' . route('school.materias.edit', $data->id) . '" class="btn btn-warning btn-sm">
                <i class="fas fa-edit"></i> Editar
            </a>
            <button class="btn btn-danger btn-sm delete-materia" data-id="' . $data->id . '">
                <i class="fas fa-trash-alt"></i> Eliminar
            </button>
        ';
            })
            ->rawColumns(['actions', 'profesores', 'horarios'])
            ->make(true);
    }

    public function create()
    {
        // Obtener los docentes y cursos
        $cursos    = Cursos::consistentes()->with('OrientationCourses')
            ->where('school_id', $this->institucionActiva()->id)
            ->get();
        Log::debug($cursos);
        $profesors = Profesors::with('user')
            ->where('school_id', $this->institucionActiva()->id)
            ->get();

        $show_message = false;
        $institucion = request()->attributes->get('institution_context')['school_id'];
        $cursosCiclos = AcademicYearCourses::with(['Cursos', 'AcademicYear'])
            ->whereHas('Cursos', function ($query) use ($institucion) { $query->where('school_id', $institucion); })
            ->whereHas('AcademicYear', function ($query) use ($institucion) { $query->where('school_id', $institucion); })->get();
        if (empty($cursos[0]) || empty($profesors[0])) {
            $show_message = true;
        }
        Log::debug($show_message ? 'true' : 'false');
        return view('materias.create', compact('cursos', 'profesors', 'show_message', 'cursosCiclos'));
    }

    public function store(Request $request)
    {
        try {
            return \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
            $institucion = $request->attributes->get('institution_context')['school_id'];
            \App\Models\Schools::whereKey($institucion)->lockForUpdate()->firstOrFail();
            // se valida la data
            $validated = $this->validateData($request);
            $curso = Cursos::consistentes()->where('school_id', $institucion)->lockForUpdate()->find($validated['curso_id']);
            if (!$curso || ($curso->orientation !== null && !\Illuminate\Support\Facades\DB::table('orientacion_cursos')
                ->where('id', $curso->orientation)->where('school_id', $institucion)->exists())) {
                throw ValidationException::withMessages(['curso_id' => 'El curso y su orientación deben pertenecer a la institución activa.']);
            }
            $ciclos = AcademicYearCourses::where('course_id', $curso->id)->lockForUpdate()->get();
            $cursoCiclo = $ciclos->first();
            if ($request->filled('academic_year_course_id')) {
                $cursoCiclo = $ciclos->firstWhere('id', (int) $validated['academic_year_course_id']);
            } elseif ($ciclos->count() !== 1) {
                throw ValidationException::withMessages(['academic_year_course_id' => 'Seleccioná explícitamente el curso y ciclo lectivo.']);
            }
            if (!$cursoCiclo || !\App\Models\AcademicYears::whereKey($cursoCiclo->academic_year_id)
                ->where('school_id', $institucion)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['academic_year_course_id' => 'El curso y ciclo lectivo no pertenecen a la institución activa.']);
            }

            // Validar que no exista una materia con el mismo nombre para ese curso
            $existeNombre = Materias::consistentes()->where('curso_id', $request->curso_id)
                ->where('nombre', $request->name)
                ->exists();

            if ($existeNombre) {
                Session::flash('danger',  'Ya existe una materia con ese nombre para el curso seleccionado.');
                return back();
            }

            $horariosIngresados = $validated['schedules'];
            $materiasOcupadas = Materias::consistentes()->where('school_id', $institucion)
                ->where(function ($consulta) use ($curso, $validated) {
                    $consulta->where('curso_id', $curso->id)->orWhereHas('materiasprofesores', function ($asignacion) use ($validated) {
                        $asignacion->whereIn('teacher_id', $validated['teachers']);
                    });
                })->pluck('id');
            $ocupados = MateriasHorarios::whereIn('subject_course_id', $materiasOcupadas)->get()->toArray();
            foreach ($horariosIngresados as $nuevo) {
                $dia = MateriasHorarios::getNumberDayWeek($nuevo['day']);
                if (!$dia) { throw ValidationException::withMessages(['schedules' => 'El día del horario no es válido.']); }
                foreach ($ocupados as $ocupado) {
                    if ((int) $ocupado['day_of_week'] === $dia
                        && strtotime($nuevo['from']) < strtotime($ocupado['end_time'])
                        && strtotime($nuevo['to']) > strtotime($ocupado['start_time'])) {
                        throw ValidationException::withMessages(['schedules' => 'Los horarios se superponen con el curso o con una asignación docente.']);
                    }
                }
                $ocupados[] = ['day_of_week' => $dia, 'start_time' => $nuevo['from'], 'end_time' => $nuevo['to']];
            }
            // se empieza a cargar la data
            $subject = Materias::create([
                'school_id'    => $institucion,
                'curso_id'     => $request->get('curso_id'),
                'code_materia' => 12,
                'nombre'       => $request->get('name'),
                'created_at'   => Carbon::now(),
                'updated_at'   => Carbon::now()
            ]);

            if (!$subject)
                return back()->with('error', 'Error al registrar la materia, volve a intentar más tarde');

            // se carga la data según ciclo lectivo
            $this->storeAcademicYearCourseMateria($subject, $cursoCiclo);
            // se carga ahora los horarios
            $this->storeSubjecSchedules($subject, $request->get('schedules'));
            // se cargan los docentes
            $this->storeSubjectTeachers($subject->id, $request->get('teachers'));

            return back()->with('success', 'Materia cargada con éxito');
            });
        } catch (ValidationException $e) {
            if ($request->expectsJson()) { throw $e; }
            return back()->withErrors($e->validator)->withInput();
        } catch (\Exception $e) {
            Log::debug($e);
            Log::debug($e->getMessage());
            return back()->with('error', 'Ocurrió un error inesperado.');
        }
    }

    private function validateData(Request $request): array
    {
        return $request->validate([
            'name'       => 'required|max:255',
            'curso_id'   => 'required|integer',
            'academic_year_course_id' => 'nullable|integer',
            'teachers'   => 'required|array|min:1',
            'teachers.*' => 'required|integer|distinct',
            'schedules'  => 'required|array|min:1',
            'schedules.*.day'  => 'required|string',
            'schedules.*.from' => 'required|date_format:H:i',
            'schedules.*.to'   => 'required|date_format:H:i|after:schedules.*.from',
        ], [
            'name.required'       => 'El nombre es obligatorio.',
            'name.max'            => 'El nombre no puede superar los 255 caracteres.',
            'curso_id.required'   => 'El curso es obligatorio.',
            'teachers.required'   => 'Debe seleccionar al menos un profesor.',
            'teachers.array'      => 'El campo de profesores debe ser un arreglo.',
            'teachers.*.integer'  => 'Cada profesor debe tener un ID válido.',
            'schedules.required'  => 'Debe definir al menos un horario.',
            'schedules.array'     => 'El campo de horarios debe ser un arreglo.',
            'schedules.*.day.required'  => 'El día del horario es obligatorio.',
            'schedules.*.from.required' => 'La hora de inicio es obligatoria.',
            'schedules.*.to.required'   => 'La hora de fin es obligatoria.',
            'schedules.*.from.date_format' => 'La hora de inicio debe tener el formato HH:MM.',
            'schedules.*.to.date_format'   => 'La hora de fin debe tener el formato HH:MM.',
            'schedules.*.to.after'         => 'La hora de fin debe ser posterior a la hora de inicio.',
        ]);
    }

    /**
     * storeAcademicYearCourseMateria
     * 
     * Se carga la relación entre el curso del ciclo lectivo y la materia
     *
     * @param  Materia $subject
     * @return void
     * @author Matías
     */
    private function storeAcademicYearCourseMateria(Materias $subject, AcademicYearCourses $cursoCiclo)
    {
        AcademicYearCourseMateria::create([
            'academic_year_course_id' => $cursoCiclo->id,
            'materia_id'              => $subject->id,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now()
        ]);
    }

    /**
     * storeSubjecSchedules
     * 
     * Se cargarn y relacionan los horarios con la materia registrada
     *
     * @param Materias $subject
     * @param array $schedules
     * @return void
     * @author Matías
     */
    private function storeSubjecSchedules(Materias $subject, array $schedules)
    {
        foreach ($schedules as $item) {
            Log::debug($item);
            MateriasHorarios::create([
                'subject_course_id' => $subject->id,
                'day_of_week'       => MateriasHorarios::getNumberDayWeek($item['day']),
                'start_time'        => $item['from'],
                'end_time'          => $item['to'],
                'created_at'        => Carbon::now(),
                'updated_at'        => Carbon::now()
            ]);
        }
    }

    /**
     *storeSubjectTeachers
     *
     * @param integer $subject_id
     * @param array $teachers
     * @author Matías
     */
    private function storeSubjectTeachers(int $subject_id, array $teachers)
    {
        foreach ($teachers as $item) {
            $institucion = request()->attributes->get('institution_context')['school_id'];
            $docente = Profesors::where('school_id', $institucion)->lockForUpdate()->find($item);
            if (!$docente || !$docente->periodoAbierto()->where('estado', 'activa')->exists()
                || !app(\App\Services\InstitutionContextService::class)->contextosValidos($docente->user)->contains(function ($contexto) use ($institucion) {
                    return $contexto['school_id'] === $institucion && $contexto['role']->name === 'Docente';
                })) {
                throw ValidationException::withMessages(['teachers' => 'El docente no tiene un vínculo vigente en la institución.']);
            }
            MateriasProf::create([
                'subject_courses_id' => $subject_id,
                'teacher_id'         => $item,
                'created_at'        => Carbon::now(),
                'updated_at'        => Carbon::now()
            ]);
        }
    }



    public function showFormEdit() {}

    public function saveEdit() {}

    /**
     * showDetail
     *
     * función destinada a mostrar la información básica de la materia.
     * @param integer $id
     * @author Matías
     */
    public function showDetail($id)
    {
        $materia = Materias::consistentes()->with([
            'cursos.orientationCourses',
            'horarios',
            'materiasprofesores.teachers.user',
            'forums' => function ($consulta) { $consulta->where('school_id', $this->institucionActiva()->id)->withCount('messages'); },
        ])->where('school_id', $this->institucionActiva()->id)
            ->findOrFail($id);
        abort_unless(app(\App\Services\AccesoInstitucionalService::class)->materias()->contains((int) $materia->id), 403);
        // Obtener horarios en formato legible
        $horarios = $materia->horarios->map(function ($h) {
            $day = MateriasHorarios::getDayWeek($h->day_of_week);
            $start = Carbon::parse($h->start_time)->format('H:i');
            $end = Carbon::parse($h->end_time)->format('H:i');
            return "$day de $start a $end hs.";
        });

        // Obtener profesores con nombre completo
        $profesores = collect($materia->materiasprofesores)->flatMap(function ($materiaProf) {
            return collect($materiaProf['teachers'])->map(function ($teacher) {
                return optional($teacher->user)->last_name . ' ' . optional($teacher->user)->name;
            });
        });

        // Total de horas semanales
        $totalHoras = $materia->horarios->reduce(function ($carry, $horario) {
            $start = Carbon::parse($horario->start_time);
            $end = Carbon::parse($horario->end_time);
            return round($carry + $end->diffInMinutes($start) / 60);
        }, 0);

        return view('materias.detail', compact('materia', 'horarios', 'profesores', 'totalHoras'));
    }
}

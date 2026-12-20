<?php

namespace App\Http\Controllers\Schools;

use App\Http\Controllers\Controller;
use App\Models\Profesors;
use App\Models\SchoolUser;
use App\Models\SchoolUserPeriod;
use App\Models\User;
use App\Services\InstitutionRoleService;
use App\Services\IdentidadPersonalService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Yajra\DataTables\Facades\DataTables;


class ProfesoresController extends Controller
{
    protected $user;

    public function __construct(User $user)
    {
        $this->middleware('auth');
        $this->user =  $user;
    }

    public function index()
    {
        return view('school.profesors.index');
    }

    public function getData()
    {
        $profesors = $this->docentesDeInstitucion()->with('subjects');

        return DataTables::of($profesors)
            ->addColumn('name', function ($prof) {
                return $prof->user->name;
            })
            ->addColumn('last_name', function ($prof) {
                return $prof->user->last_name;
            })
            ->addColumn('email', function ($prof) {
                return $prof->user->email;
            })
            ->addColumn('count_materias', function ($prof) {
                return $prof->subjects->count(); // Cuenta las materias asociadas
            })
            ->addColumn('actions', function ($prof) {
                return '
            <a href="' . route('school.docentes.profile', $prof->id) . '" class="btn btn-info btn-sm">
                <i class="fas fa-eye"></i> Ver Perfil
            </a>
            <a href="' . route('school.docentes.edit', $prof->id) . '" class="btn btn-warning btn-sm">
                <i class="fas fa-edit"></i> Editar
            </a>
            <a class="btn btn-secondary btn-sm" href="' . route('school.perfiles.vigencia.show', ['docente', $prof->id]) . '">Gestionar vigencia</a>
        ';
            })
            ->rawColumns(['actions'])
            ->make(true);
    }

    public function showFormNew()
    {
        return view('school.profesors.create');
    }

    public function saveNewDocente(Request $request)
    {
        $request->validate(['tipo_alta' => 'sometimes|in:nueva,existente']);
        if ($request->input('tipo_alta') === 'existente') {
            return app(\App\Http\Controllers\InvitacionInstitucionalController::class)->solicitarPerfil($request, 'Docente');
        }
        $identidad = app(IdentidadPersonalService::class);
        $identidad->prepararDocumento($request);
        // Validación de los datos
        $validated = $request->validate(array_merge([
            'last_name'        => 'required|string|max:255',
            'name'             => 'required|string|max:255',
            'email'            => 'required|email|unique:users,email',
            'fecha_nacimiento' => 'nullable|date',
            'genero'           => 'nullable|string|in:masculino,femenino,otro',
            'direccion'        => 'nullable|string|max:255',
            'telefono'         => 'nullable|string|max:20',
            'nacionalidad'     => 'nullable|string|max:50',
            'profile_photo'    => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ], $identidad->reglasDocumento()), ['email.unique' => 'No se pudo completar el alta con los datos informados. Podés solicitar una vinculación con aceptación del titular.']);

        $schoolId = $request->attributes->get('institution_context')['school_id'];
        DB::transaction(function () use ($request, $validated, $schoolId, $identidad) {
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
            'reason' => 'Alta de docente',
        ]);
            app(InstitutionRoleService::class)->asignar($user, $membership, 'Docente');

        // Subir foto de perfil si existe
        if ($request->hasFile('profile_photo')) {

            $imagePath = $request->file('profile_photo')->store('profile_images', 'public');
            $user->image_profile = $imagePath;
            $user->save(); // Guardar la foto de perfil en users
        }

        // Creación del nuevo docente
        $prof = new Profesors();
        $prof->school_user_id   = $membership->id;
        $prof->user_id          = $user->id;
        $prof->school_id        = $schoolId;



        // Guardar el docente en la base de datos
        $prof->save();

        // Redirigir con un mensaje de éxito
        });

        return redirect()->route('school.docentes.index')->with('success', 'Docente creado con éxito');
    }

    public function showFormEdit(int $docente_id)
    {
        $docente = $this->docentesDeInstitucion()->findOrFail($docente_id);

        // Retornar la vista con los datos del docente
        return view('school.profesors.edit', compact('docente'));
    }

    public function saveEdit(Request $request)
    {
        $request->validate(['profesor_id' => 'required|integer']);
        $prof = $this->docentesDeInstitucion()->findOrFail($request->profesor_id);
        app(IdentidadPersonalService::class)->protegerDatosGlobales($request, $prof->user);

        return redirect()->route('school.docentes.index')
            ->with('success', 'Los datos globales del docente se conservaron sin cambios.');
    }

    /**
     * destroy
     *
     * @param integer $id
     * @return void
     */
    public function destroy(int $id)
    {
        return response()->json(app(\App\Services\VigenciaPerfilService::class)->operar(request(), 'docente', $id, 'baja'));
    }

    public function showProfile(int $user_prof_id)
    {
        // Buscar el  por ID
        $prof = $this->docentesDeInstitucion()->findOrFail($user_prof_id);
        // Devolver la vista con los datos del pro$prof
        return view('school.profesors.profile.index', compact('prof'));
    }

    private function docentesDeInstitucion()
    {
        $schoolId = request()->attributes->get('institution_context')['school_id'] ?? null;
        abort_unless($schoolId, 403);
        return Profesors::with('user')->where('school_id', $schoolId);
    }
}

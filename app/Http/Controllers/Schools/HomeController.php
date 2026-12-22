<?php

namespace App\Http\Controllers\Schools;

use App\Http\Controllers\Controller;
use App\Models\Messages;
use App\Models\Cursos;
use App\Models\Eventos;
use App\Models\Materias;
use App\Models\Students;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class HomeController extends Controller
{

    const RANGO_DIAS_EVENTOS_SHOW = 7;
    const CANT_EVENTOS            = 10;

    /**
     * index
     * 
     * Listado de cursos
     * Listado de últimos eventos
     * Tabla con data de cursos
     * 
     * @author Matías
     */
    public function index()
    {
        $data_school   = $this->institucionActiva();
        $cursos        = Cursos::consistentes()->where('school_id', $data_school->id)->take(5)->get();
        $eventos       = $this->getLastEvents($data_school->id);
        $totalEventos  = Eventos::consistentes()->where('school_id', $data_school->id)->count();
        $totalAlumnos  = Students::where('school_id', $data_school->id)->count();
        $totalCursos = Cursos::consistentes()->where('school_id', $data_school->id)->count();

        return view('school.index', compact('cursos', 'eventos', 'totalEventos', 'totalAlumnos', 'totalCursos'));
    }

    /**
     * getLastEvents
     *
     * @param integer $id_school
     * @author Matías
     */
    public function getLastEvents(int $id_school)
    {
        abort_unless($id_school === $this->institucionActiva()->id, 403);
        $eventos =  Eventos::consistentes()->where('school_id', $id_school)
            ->where('fecha', '>=', now()->subDays(self::RANGO_DIAS_EVENTOS_SHOW))
            ->take(self::CANT_EVENTOS)
            ->get();

        if (isset($eventos[0])) {
            $data_eventos = [];

            foreach ($eventos as $item) {
                $curso   = Cursos::consistentes()->where('id', $item->curso_id)->first();
                $materia = Materias::consistentes()->where('id', $item->materia_id)->first();

                $data_eventos[] = [
                    'title'       => $item->title,
                    'description' => $item->description,
                    'fecha'       => $item->fecha,
                    'curso'       => $curso ? $curso->name : '',
                    'materia'     => $materia ? $materia->nombre : '',
                ];
            }

            return $data_eventos;
        }
        return null;
    }

    public function getCourses(int $id_school)
    {
        abort_unless($id_school === $this->institucionActiva()->id, 403);
        return Cursos::consistentes()->where('school_id', $id_school)->get();
    }
}

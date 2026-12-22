<?php

namespace Database\Seeders;

use App\Models\Comunicado;
use App\Models\Cursos;
use App\Models\Schools;
use App\Models\User;
use App\Services\AdjuntosInstitucionalesService;
use App\Services\InstitutionContextService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ComunicadosInstitucionalesQaSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local') || DB::connection()->getDriverName() !== 'mysql'
            || DB::connection()->getDatabaseName() !== 'ave'
            || !in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)
            || !Schema::hasTable('comunicados')) {
            throw new RuntimeException('Comunicados QA requiere el esquema local de AVE.');
        }

        app(AdjuntosInstitucionalesService::class)->transaccion(function ($archivos) {
            $colegio = User::where('email', 'colegio.multi@example.test')->where('numero_documento', 'QA-COLEGIO.MULTI')->where('last_name', 'Prueba')->sole();
            foreach (['A', 'B'] as $letra) {
                $escuela = Schools::where('name', 'AVE012 Colegio '.$letra)->where('description', 'Institución ficticia AVE-012')->where('user_id', $colegio->id)->sole();
                if (!app(InstitutionContextService::class)->contextosValidos($colegio)->contains(function ($contexto) use ($escuela) {
                    return $contexto['school_id'] === $escuela->id && $contexto['role']->name === 'Colegio';
                })) {
                    throw new RuntimeException('El Colegio QA debe tener un contexto vigente.');
                }
                $curso = Cursos::where('school_id', $escuela->id)->where('name', 'Curso '.$letra)->whereHas('academicYearCourses.AcademicYear', function ($consulta) {
                    $consulta->where('status', 1)->whereColumn('academic_years.school_id', 'cursos.school_id');
                })->orderBy('id')->firstOrFail();
                for ($numero = 1; $numero <= 14; $numero++) {
                    $audiencias = [
                        2 => ['role:Alumno'],
                        3 => ['course:'.$curso->id.':Alumno', 'course:'.$curso->id.':Padre'],
                        4 => ['role:Docente'],
                        5 => ['course:'.$curso->id],
                    ];
                    $destinatarios = $audiencias[$numero] ?? ['0'];
                    $comunicado = Comunicado::firstOrCreate(['school_id' => $escuela->id, 'user_id' => $colegio->id,
                        'titulo' => 'QA Comunicados '.$letra.' '.str_pad($numero, 2, '0', STR_PAD_LEFT)], [
                        'contenido' => 'Publicación ficticia para revisar comunicados institucionales.',
                        'destinatarios' => $destinatarios, 'destacado' => $numero === 1,
                        'comentarios_habilitados' => $numero % 2 === 1, 'publicado_at' => $numero === 13 ? null : now(),
                        'archivado_at' => $numero === 14 ? now() : null,
                    ]);
                    if ($numero === 1 && $comunicado->wasRecentlyCreated) {
                        $archivo = UploadedFile::fake()->image('qa-comunicados-'.$letra.'.png', 640, 360);
                        $comunicado->adjuntos()->create(['file_path' => $archivos->guardar($archivo, 'comunicados'),
                            'file_name' => $archivo->getClientOriginalName(), 'mime_type' => 'image/png']);
                        $comunicado->comentarios()->create(['user_id' => $colegio->id, 'contenido' => 'Comentario ficticio QA.']);
                    }
                    if ($numero === 2 && !$comunicado->adjuntos()->where('file_name', 'qa-comunicados-'.$letra.'.pdf')->exists()) {
                        $archivo = UploadedFile::fake()->createWithContent('qa-comunicados-'.$letra.'.pdf', $this->documentoPdf($letra));
                        $comunicado->adjuntos()->create(['file_path' => $archivos->guardar($archivo, 'comunicados'),
                            'file_name' => $archivo->getClientOriginalName(), 'mime_type' => 'application/pdf']);
                    }
                }
            }
        });
    }

    private function documentoPdf(string $letra): string
    {
        $contenido = "BT /F1 18 Tf 50 750 Td (AVE - Documento ficticio QA $letra) Tj ET\n";
        $objetos = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($contenido)." >>\nstream\n".$contenido.'endstream',
        ];
        $pdf = "%PDF-1.4\n";
        $referencias = "0000000000 65535 f \n";
        foreach ($objetos as $indice => $objeto) {
            $referencias .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($indice + 1)." 0 obj\n".$objeto."\nendobj\n";
        }
        $inicio = strlen($pdf);
        return $pdf."xref\n0 6\n".$referencias."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$inicio."\n%%EOF\n";
    }
}

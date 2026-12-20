<h5 class="card-title mb-3">Inscripciones</h5>
<div class="table-responsive">
    <table class="table table-striped table-hover">
        <thead><tr><th>Curso</th><th>Ciclo lectivo</th><th>Estado de inscripción</th></tr></thead>
        <tbody>
            @forelse ($alumno->inscripciones as $inscripcion)
                <tr>
                    <td>{{ optional($inscripcion->academicYearCourse->Cursos)->name }}</td>
                    <td>{{ optional($inscripcion->academicYearCourse->AcademicYear)->name }}</td>
                    <td>@include('partials.estado', ['estado' => $inscripcion->status])</td>
                </tr>
            @empty
                <tr><td colspan="3" class="text-center text-muted py-4">Sin inscripciones registradas.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

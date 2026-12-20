<div class="card mb-4">
    <div class="card-header"><h5 class="card-title">Vincular una cuenta existente</h5></div>
    <form action="{{ $accion }}" method="POST">
        @csrf
        @include('invitaciones.contexto')
        <input type="hidden" name="tipo_alta" value="existente">
        <div class="card-body">
            @if (session('status'))
                <div class="alert alert-success">{{ session('status') }} {{ session('referencia') }}</div>
            @endif
            <p>Ingresá el correo de la cuenta. No se mostrarán datos de otras instituciones ni se modificarán vínculos hasta que el titular acepte.</p>
            <div class="form-group form-group-default">
                <label for="correo-vinculacion">Email de la cuenta a invitar</label>
                <input type="email" class="form-control" id="correo-vinculacion" name="email" required>
                @error('email')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
            </div>
            @if ($rol === 'Alumno')
                <div class="form-group form-group-default">
                    <label for="curso-vinculacion">Curso y ciclo lectivo</label>
                    <select id="curso-vinculacion" name="academic_year_course_id" class="form-control" required>
                        <option value="">Seleccione el curso y ciclo</option>
                        @foreach ($cursos as $curso)
                            <option value="{{ $curso->id }}">{{ $curso->Cursos->name }} — {{ $curso->AcademicYear->name }}</option>
                        @endforeach
                    </select>
                    @error('academic_year_course_id')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                </div>
            @endif
            <button class="btn btn-primary mr-2 mb-2">Solicitar aceptación del titular</button>
            <a href="{{ route('school.invitaciones.index') }}" class="btn btn-secondary mb-2">Ver solicitudes</a>
        </div>
    </form>
</div>

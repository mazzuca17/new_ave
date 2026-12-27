@foreach (['status' => 'success', 'success' => 'success', 'danger' => 'danger', 'error' => 'danger'] as $claveMensaje => $claseMensaje)
    @if (session($claveMensaje))
        <div class="alert alert-{{ $claseMensaje }}" role="alert">{{ session($claveMensaje) }}</div>
    @endif
@endforeach
@if (isset($errors) && $errors->any())
    <div class="alert alert-danger" role="alert"><ul class="mb-0 pl-3">
        @foreach (array_unique($errors->all()) as $mensaje)
            <li>{{ $mensaje }}</li>
        @endforeach
    </ul></div>
@endif

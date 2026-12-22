@push('styles')
    <link rel="stylesheet" href="{{ asset('css/mensajeria-institucional.css') }}">
@endpush
<nav class="d-flex flex-wrap align-items-center mb-2" aria-label="Bandejas de mensajes">
    <a class="btn btn-primary mr-2 mb-2" href="{{ route('mensajes.create') }}" @if(request()->routeIs('mensajes.create', 'mensajes.forward')) aria-current="page" @endif><i class="fas fa-pencil-alt mr-1"></i> Redactar</a>
    @foreach (['index' => 'Recibidos', 'enviados' => 'Enviados', 'drafts' => 'Borradores'] as $ruta => $nombre)
        @php($activa = request()->routeIs('mensajes.'.$ruta, 'mensajes.'.(['index' => 'show', 'enviados' => 'show_sent', 'drafts' => 'edit'][$ruta])))
        <a class="btn {{ $activa ? 'btn-secondary active' : 'btn-light' }} mr-2 mb-2" href="{{ route('mensajes.'.$ruta) }}" @if($activa) aria-current="page" @endif>
            {{ $nombre }}
            @if ($ruta === 'index' && $count_no_read)
                <span class="badge badge-primary">{{ $count_no_read }}</span>
            @endif
        </a>
    @endforeach
</nav>
@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger">
        @foreach ($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

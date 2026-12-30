<div class="dropdown d-inline-block mb-2 mr-2">
    <button class="btn btn-outline-primary btn-sm dropdown-toggle" data-toggle="dropdown" data-boundary="viewport" aria-expanded="false">
        <i class="fas fa-file-alt mr-1"></i> Archivo
    </button>
    <div class="dropdown-menu">
        @if($plantilla ?? false)
            <button class="dropdown-item" data-toggle="modal" data-target="#importar">Importar</button>
            <div class="dropdown-divider"></div>
        @endif
        @foreach(['xlsx' => 'Excel', 'csv' => 'CSV'] as $formato => $nombre)
            <a class="dropdown-item" href="{{ route($ruta, $parametros + ['formato' => $formato]) }}">Exportar {{ $nombre }}</a>
        @endforeach
        @if($plantilla ?? false)
            <div class="dropdown-divider"></div>
            @foreach(['xlsx' => 'Excel', 'csv' => 'CSV'] as $formato => $nombre)
                <a class="dropdown-item" href="{{ route($ruta, $parametros + ['formato' => $formato, 'plantilla' => 1]) }}">Descargar plantilla {{ $nombre }}</a>
            @endforeach
        @endif
    </div>
</div>


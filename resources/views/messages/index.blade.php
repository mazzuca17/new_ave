@extends('layouts.app_system')

@section('content')
    <div class="container mensajeria"><div class="page-inner">
        <h2 class="page-title">Mensajería interna</h2>
        @include('messages.options')
        <div class="card"><div class="card-body">
            <h3 class="card-title mb-3">Recibidos</h3>
            @include('messages.filtros', ['recibidos' => true])
            @forelse ($messages as $item)
                <div class="border-bottom py-3 {{ $item->is_read ? '' : 'bg-light' }}">
                    @include('forums.autor', ['autor' => $item->email->sender, 'fecha' => $item->email->created_at])
                    <a class="d-block {{ $item->is_read ? '' : 'font-weight-bold' }}" style="overflow-wrap: anywhere" href="{{ route('mensajes.show', $item->email->id) }}">{{ $item->email->subject }}</a>
                    <div class="text-muted" style="overflow-wrap: anywhere">{{ \Illuminate\Support\Str::limit(strip_tags($item->email->body), 120) }}</div>
                    <span class="badge {{ $item->is_read ? 'badge-success' : 'badge-primary' }}">{{ $item->is_read ? 'Leído' : 'Sin leer' }}</span>
                    @if ($item->email->attachments->isNotEmpty())<span class="badge badge-light"><i class="fas fa-paperclip"></i> Adjuntos</span>@endif
                </div>
            @empty
                <div class="text-center text-muted py-4"><i class="fas fa-inbox fa-2x mb-2"></i><p>No hay mensajes recibidos.</p></div>
            @endforelse
            <div class="mt-3">{{ $messages->links() }}</div>
        </div></div>
    </div></div>
@endsection

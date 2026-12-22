@extends('layouts.app_system')

@section('content')
    <div class="container mensajeria"><div class="page-inner">
        <h2 class="page-title">Mensajería interna</h2>
        @include('messages.options')
        <div class="card"><div class="card-body">
            <h3 class="card-title mb-3">{{ $borradores ? 'Borradores' : 'Enviados' }}</h3>
            @if ($borradores && !\Illuminate\Support\Facades\Schema::hasColumn('emails', 'is_draft'))
                <div class="alert alert-info">Los borradores estarán disponibles al aplicar la migración de mensajería.</div>
            @endif
            @include('messages.filtros', ['recibidos' => false])
            @forelse ($messages as $item)
                <div class="border-bottom py-3">
                    <a class="font-weight-bold d-block" style="overflow-wrap: anywhere" href="{{ route($borradores ? 'mensajes.edit' : 'mensajes.show_sent', $item->id) }}">{{ $item->subject ?: '(Sin asunto)' }}</a>
                    <div style="overflow-wrap: anywhere">Para: {{ $item->recipients->pluck('recipient.name')->implode(', ') ?: 'Sin destinatarios' }}</div>
                    <small class="text-muted">{{ $item->updated_at->format('d/m/Y H:i') }}</small>
                    @unless ($borradores)
                        <span class="badge badge-light">{{ $item->recipients->where('is_read', true)->count() }}/{{ $item->recipients->count() }} leídos</span>
                    @endunless
                    @if ($item->attachments->isNotEmpty())<span class="badge badge-light"><i class="fas fa-paperclip"></i> Adjuntos</span>@endif
                </div>
            @empty
                <div class="text-center text-muted py-4"><i class="fas fa-envelope fa-2x mb-2"></i><p>{{ $borradores ? 'No hay borradores.' : 'No has enviado mensajes.' }}</p></div>
            @endforelse
            <div class="mt-3">{{ $messages->links() }}</div>
        </div></div>
    </div></div>
@endsection

@extends('layouts.app_system')

@section('content')
    <div class="content">
        <div class="page-inner">
            <div class="page-header">
                <h4 class="page-title">Todas las notificaciones</h4>
            </div>

            <div class="row">
                <div class="col-md-12">
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <div class="list-group">
                                @forelse ($notifications as $notification)
                                    @php
                                        $url = $notification->data['url'] ??
                                            (isset($notification->data['announcement_id'])
                                                ? route('mensajes.show', $notification->data['announcement_id'])
                                                : '#');
                                    @endphp
                                    <div class="list-group-item d-block">
                                        <a href="{{ $url }}" class="d-block text-break" style="overflow-wrap: anywhere;">
                                            <div class="d-flex flex-wrap justify-content-between">
                                                <h5 class="mb-1">{{ $notification->data['subject'] ?? ($notification->data['title'] ?? 'Notificación') }}</h5>
                                                <small>{{ \Illuminate\Support\Str::ucfirst($notification->created_at->diffForHumans()) }}</small>
                                            </div>
                                            <p class="mb-1">{{ $notification->data['message'] ?? ($notification->data['content'] ?? 'Tenés una nueva notificación.') }}</p>
                                        </a>
                                        @if ($notification->read_at)
                                            <span class="badge badge-secondary">Leída</span>
                                        @else
                                            <form method="POST" action="{{ route('notifications.read', $notification->id) }}" class="mt-2">
                                                @csrf
                                                @include('invitaciones.contexto')
                                                <button type="submit" class="btn btn-sm btn-outline-primary">Marcar como leída</button>
                                            </form>
                                        @endif
                                    </div>
                                @empty
                                    <p class="text-muted">No tenés notificaciones.</p>
                                @endforelse
                            </div>
                            <div class="mt-3">{{ $notifications->links() }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

<div class="d-flex align-items-center mb-2" style="min-width: 0;">
    @if ($autor->image_profile)
        <img src="{{ asset('storage/' . $autor->image_profile) }}" class="rounded-circle mr-2" width="40" height="40" style="object-fit: cover;" alt="">
    @else
        <span class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center mr-2 flex-shrink-0" style="width: 40px; height: 40px;">{{ mb_strtoupper(mb_substr($autor->name, 0, 1) . mb_substr($autor->last_name ?? '', 0, 1)) }}</span>
    @endif
    <div style="min-width: 0; overflow-wrap: anywhere;">
        <strong class="d-block">{{ $autor->last_name }} {{ $autor->name }}</strong>
        <small class="text-muted">{{ ucfirst($fecha->locale('es')->diffForHumans()) }}</small>
    </div>
</div>
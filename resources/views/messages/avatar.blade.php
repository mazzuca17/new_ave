@if ($usuario->image_profile)
    <img src="{{ asset('storage/' . $usuario->image_profile) }}" class="rounded-circle mr-2 flex-shrink-0" width="32" height="32" style="object-fit: cover" alt="">
@else
    <span class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center mr-2 flex-shrink-0" style="width: 32px; height: 32px" aria-hidden="true">{{ mb_strtoupper(mb_substr($usuario->name, 0, 1) . mb_substr($usuario->last_name ?? '', 0, 1)) }}</span>
@endif

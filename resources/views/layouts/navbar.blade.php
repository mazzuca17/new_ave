 <!-- Navbar Header -->
 <nav class="navbar navbar-header navbar-expand-lg" data-background-color="dark2">

     <div class="container-fluid flex-wrap">
         @auth
             <div class="text-white py-1 mr-2 d-none d-lg-block" style="min-width: 0; max-width: 100%; font-size: .85rem;">
                 @include('layouts.contexto_activo')
             </div>
         @endauth
         <ul class="navbar-nav topbar-nav ml-md-auto align-items-center">
             @auth
             <li class="nav-item dropdown hidden-caret">
                 <a class="nav-link" data-toggle="dropdown" href="#" aria-expanded="false">
                     <i class="fas fa-layer-group"></i>
                 </a>
                 @include('layouts.acciones_rapidas')
             </li>

             <!-- Notificaciones -->
             <li class="nav-item dropdown hidden-caret">
                 <a class="nav-link dropdown-toggle" href="#" id="notifDropdown" role="button"
                     data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                     <i class="fa fa-bell"></i>
                     @if ($notifications->count() > 0)
                         <span class="notification">{{ $notifications->count() }}</span>
                     @endif
                 </a>
                 <ul class="dropdown-menu notif-box animated fadeIn" aria-labelledby="notifDropdown">
                     <li>
                         <div class="dropdown-title">
                             {{ trans_choice('notificaciones.nuevas', $notifications->count()) }}
                         </div>
                     </li>
                     <li>
                         <div class="notif-scroll scrollbar-outer">
                             <div class="notif-center">
                                 @forelse ($notifications as $notification)
                                     @php
                                         $url = $notification->data['url'] ??
                                             (isset($notification->data['announcement_id'])
                                                 ? route('mensajes.show', $notification->data['announcement_id'])
                                                 : '#');
                                         $icon = $notification->data['icon'] ?? 'fa-envelope';
                                     @endphp
                                     <a href="{{ $url }}"
                                         @if (in_array($notification->type, [
                                             \App\Notifications\CalificacionesNotification::class,
                                             \App\Notifications\AnnouncementNotification::class,
                                             \App\Notifications\ComunicadoPublicadoNotification::class,
                                             \App\Notifications\ChatMensajeNotification::class,
                                             \App\Notifications\ForumMessageNotification::class,
                                         ], true))
                                             data-notificacion-institucional
                                         @endif
                                         @if ($notification->type === \App\Notifications\ChatMensajeNotification::class)
                                             data-chat-conversacion="{{ $notification->data['conversacion_id'] }}"
                                             data-chat-mensaje="{{ $notification->data['mensaje_id'] }}"
                                         @endif>
                                         <div class="notif-icon notif-primary flex-shrink-0"> <i class="fa {{ $icon }}"></i> </div>
                                         <div class="notif-content" style="min-width: 0; overflow-wrap: anywhere;">
                                             <span class="block">
                                                 {{ $notification->data['subject'] ?? ($notification->data['title'] ?? 'Nueva notificación') }}
                                             </span>
                                             <span class="time">
                                                 {{ \Illuminate\Support\Str::ucfirst($notification->created_at->diffForHumans()) }}
                                             </span>
                                         </div>
                                     </a>
                                 @empty
                                     <a class="dropdown-item text-muted">No hay notificaciones</a>
                                 @endforelse
                             </div>
                         </div>
                     </li>
                     @if ($rolEncabezado === 'Superadmin' || ($contextoNavegacion))
                     <li>
                         <a class="see-all" href="{{ route('notifications.index') }}">
                             Ver todas las notificaciones <i class="fa fa-angle-right"></i>
                         </a>
                     </li>
                     @endif
                 </ul>
             </li>
             <!-- Fin Notificaciones -->
             <script>
                 window.addEventListener('pageshow', function (evento) {
                     if (evento.persisted) window.location.reload();
                 });
             </script>

             <!-- Sección perfil -->
             <li class="nav-item dropdown hidden-caret">
                 <a class="dropdown-toggle profile-pic" data-toggle="dropdown" href="#" aria-expanded="false">
                     <div class='avatar-sm float-left mr-2'><img src='{{ asset('img/profile.jpg') }}'
                             class='avatar-img'></div>
                 </a>
                 <ul class="dropdown-menu dropdown-user animated fadeIn dropdown-menu-right" style="width: 290px; max-width: calc(100vw - 24px);">
                     <div class="dropdown-user-scroll scrollbar-outer" style="overflow-wrap: anywhere;">
                         <li>
                             <div class="dropdown-divider"></div>
                             <a class="dropdown-item text-wrap" href="{{ route('institution.context.index') }}">Mis perfiles</a>
                             <a class="dropdown-item text-wrap" href="{{ route('invitaciones.index') }}"><i class="fas fa-envelope mr-2" aria-hidden="true"></i>Mis invitaciones</a>
                             <a class="dropdown-item text-wrap" href="{{ route('responsabilidades.index') }}"><i class="fas fa-users mr-2" aria-hidden="true"></i>Mis responsabilidades y consentimientos</a>
                             <a class="dropdown-item text-wrap" href="{{ route('designaciones.index') }}"><i class="fas fa-user-shield mr-2" aria-hidden="true"></i>Mis designaciones administrativas</a>
                             <a class="dropdown-item text-wrap" href="../ayuda.html">Ayuda</a>
                             <div class="dropdown-divider"></div>
                             <a class="dropdown-item text-wrap" href="{{ route('logout') }}"
                                 onclick="event.preventDefault();
                                             document.getElementById('logout-form').submit();">
                                 {{ __('Cerrar sesión') }}
                             </a>

                             <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                                 @csrf
                             </form>
                         </li>
                     </div>
                 </ul>
             </li>
             <!-- FIN Sección perfil -->
             @else
                 <li class="nav-item"><a class="nav-link" href="{{ route('login') }}">Iniciar sesión</a></li>
             @endauth
         </ul>
     </div>
 </nav>
 <!-- End Navbar -->

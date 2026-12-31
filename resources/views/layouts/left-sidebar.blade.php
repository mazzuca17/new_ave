<!-- Sidebar -->
<div class="sidebar sidebar-style-2">
    <div class="sidebar-wrapper scrollbar scrollbar-inner">
        <div class="sidebar-content">
            <!-- Usuario-->
            <div class="user">
                <div class='avatar-sm float-left mr-2'><img src='{{ asset('img/profile.jpg') }}'
                        class='avatar-img rounded-circle'></div>
                <div class="info" style="min-width: 0; overflow-wrap: anywhere; white-space: normal;">
                    <a data-toggle="collapse" href="#collapseExample" aria-expanded="true" style="white-space: normal;">
                        <span>
                            <h4>{{ Auth::user()->name }}</h4>
                            <span class="user-level" style="white-space: normal;">{{ Auth::user()->email }}</span>
                        </span>
                    </a>
                    <div class="clearfix"></div>
                    @include('layouts.contexto_activo')

                    <div class="collapse in" id="collapseExample">
                        <ul class="nav">
                            @if ($contextoNavegacion)
                            <li>
                                <a href="misdatos.php">
                                    <span class="link-collapse">Mis datos</span>
                                </a>
                            </li>
                            <li>
                                <a href="../../centroayuda.html" target="_blank">
                                    <span class="link-collapse">Ayuda</span>
                                </a>
                            </li>
                            <li>
                                <a href="elegirfotoperfil.php">
                                    <span class="link-collapse">Cambiar foto de perfil</span>
                                </a>
                            </li>

                            @endif
                            <li>
                                <a href="{{ route('logout') }}"
                                    onclick="event.preventDefault();
                                                     document.getElementById('logout-form').submit();">
                                    <span class="link-collapse">{{ __('Cerrar sesión') }}
                                    </span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            <ul class="nav nav-primary">
                @include('layouts.sidebar.sidebar_global')

                @if ($rolEncabezado === 'Superadmin')
                    @include('layouts.sidebar.sidebar_admin')
                @endif

                @if ($rolEncabezado === 'Colegio' && $contextoNavegacion)
                    @include('layouts.sidebar.sidebar_school')
                @endif

                @if (in_array($rolEncabezado, ['Docente', 'Alumno', 'Padre'], true) && $contextoNavegacion)
                    <li class="nav-item">
                        <a href="{{ route('consultas.calificaciones') }}">
                            <i class="fas fa-book"></i>
                            <p>{{ $rolEncabezado === 'Docente' ? 'Consultas e informes' : 'Calificaciones' }}</p>
                        </a>
                    </li>
                @endif
                @if (in_array($rolEncabezado, ['Docente', 'Alumno'], true) && $contextoNavegacion)
                    <li class="nav-item">
                        <a href="{{ route('forums.index') }}"><i class="fas fa-comments"></i><p>Foros</p></a>
                    </li>
                @endif

                @if (in_array($rolEncabezado, ['Docente', 'Alumno', 'Padre'], true) && $contextoNavegacion)
                    <li class="nav-item {{ request()->routeIs('mensajes.*') ? 'active' : '' }}">
                        <a href="{{ route('mensajes.index') }}"><i class="fas fa-envelope"></i><p>Mensajería</p></a>
                    </li>
                @endif

                @if (in_array($rolEncabezado, ['Colegio', 'Docente', 'Alumno', 'Padre'], true) && $contextoNavegacion && app(\App\Services\AccesoInstitucionalService::class)->puedeUsarMensajeria(auth()->user(), $rolEncabezado, $contextoNavegacion['school_id']))
                    <li class="nav-item {{ request()->routeIs('chat.*') ? 'active' : '' }}">
                        <a href="{{ route('chat.index') }}"><i class="fas fa-comment"></i><p>Chat institucional</p></a>
                    </li>
                    <li class="nav-item {{ request()->routeIs('comunicados.*') ? 'active' : '' }}">
                        <a href="{{ route('comunicados.index') }}"><i class="fas fa-bullhorn"></i><p>Comunicados</p></a>
                    </li>
                @endif

                @if ($rolEncabezado === 'Docente' && $contextoNavegacion)
                    <li class="nav-item">
                        <a href="{{ route('docente.evaluaciones-online.index') }}">
                            <i class="fas fa-list-ul"></i>
                            <p>Evaluaciones online</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('docente.calificaciones.index') }}">
                            <i class="fas fa-clipboard-list"></i>
                            <p>Calificaciones</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('docente.dashboard') }}">
                            <i class="fas fa-tachometer-alt"></i>
                            <p>Inicio docente</p>
                        </a>
                    </li>
                @endif



            </ul>
        </div>
    </div>
</div>
<!-- End Sidebar -->

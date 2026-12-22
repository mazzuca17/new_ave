<style>
    @media (max-width: 991.98px) {
        .main-header .logo-header .logo_navbar { width: 80px !important; padding: .5rem !important; }
        .main-header .logo-header { display: flex; align-items: center; }
        .main-header .logo-header .ave-contexto-activo { line-height: 1.15; }
    }
    .main-header .navbar-header .dropdown-user .dropdown-item { white-space: normal; }
    .sidebar .nav .nav-item a p { white-space: normal; overflow-wrap: anywhere; line-height: 1.3; }
    .sidebar .user .info .user-level { white-space: normal; overflow-wrap: anywhere; }
</style>
<div class="main-header">
    <!-- Logo Header -->
    <div class="logo-header" data-background-color="dark2">

        <a href="{{ route('home') }}">
            <img src="{{ asset('img/logo-1.png') }}" alt="navbar brand" class="navbar-brand logo_navbar">
        </a>


        @auth
        <div class="d-lg-none text-white ml-2 mr-2" style="font-size: .7rem; min-width: 0; flex: 1; line-height: 1.2;">
            @include('layouts.contexto_activo')
        </div>
        <button class="navbar-toggler sidenav-toggler ml-auto" type="button" data-toggle="collapse"
            data-target="collapse" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon">
                <i class="icon-menu"></i>
            </span>
        </button>
        <button class="topbar-toggler more"><i class="icon-options-vertical"></i></button>
        <div class="nav-toggle">
            <button class="btn btn-toggle sidenav-overlay-toggler">
                <i class="icon-menu"></i>
            </button>
        </div>
        @endauth
    </div>
    <!-- End Logo Header -->

    @include('layouts.navbar')
</div>

<div class="main-header">
    <!-- Logo Header -->
    <div class="logo-header" data-background-color="dark2">

        <a href="{{ route('home') }}">
            <img src="{{ asset('img/logo-1.png') }}" alt="navbar brand" class="navbar-brand logo_navbar">
        </a>


        @auth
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

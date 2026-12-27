<!DOCTYPE html>
<html lang="es">

<head>
    @if (session(\App\Services\InstitutionContextService::SESSION_SCHOOL))
        <script src="{{ asset('js/contexto-institucional.js') }}"
            data-school="{{ session(\App\Services\InstitutionContextService::SESSION_SCHOOL) }}"
            data-role="{{ session(\App\Services\InstitutionContextService::SESSION_ROLE) }}"
            data-token="{{ session(\App\Services\InstitutionContextService::SESSION_TOKEN) }}"></script>
    @endif
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <title>Inicio | AVE {{ Auth::user()->roles[0]->name }}</title>
    <meta content='width=device-width, initial-scale=1.0, shrink-to-fit=no' name='viewport' />
    <link rel="icon" href="{{ asset('img/icon.png') }}" type="image/x-icon" />

    <!-- Fonts and icons -->
    <script src="{{ asset('js/plugin/webfont/webfont.min.js') }}"></script>
    <script>
        WebFont.load({
            google: {
                "families": ["Lato:300,400,700,900"]
            },
            custom: {
                "families": ["Flaticon", "Font Awesome 5 Solid", "Font Awesome 5 Regular", "Font Awesome 5 Brands",
                    "simple-line-icons"
                ],
                urls: ["{{ asset('css/fonts.min.css') }}"]
            },
            active: function() {
                sessionStorage.fonts = true;
            }
        });
    </script>

    <!-- CSS Files -->
    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/atlantis.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/login.css') }}">

    <!-- CSS Just for demo purpose, don't include it in your project -->
    <link rel="stylesheet" href="{{ asset('css/demo.css') }}">
    @stack('styles')
</head>

<body>
    <div class="wrapper overlay-sidebar">
        @include('layouts.navegacion')





        <div class="main-panel">
            @yield('content')


            @include('layouts.footer-system')
        </div>



    </div>

    @include('layouts.scripts_navegacion')

    <!-- Chart JS -->
    <script src="{{ asset('js/plugin/chart.js/chart.min.js') }}"></script>

    <!-- jQuery Sparkline -->
    <script src="{{ asset('js/plugin/jquery.sparkline/jquery.sparkline.min.js') }}"></script>

    <!-- Chart Circle -->
    <script src="{{ asset('js/plugin/chart-circle/circles.min.js') }}"></script>

    <!-- Datatables -->
    <script src="{{ asset('js/plugin/datatables/datatables.min.js') }}"></script>

    <!-- jQuery Vector Maps -->
    <script src="{{ asset('js/plugin/jqvmap/jquery.vmap.min.js') }}"></script>
    <script src="{{ asset('js/plugin/jqvmap/maps/jquery.vmap.world.js') }}"></script>

    <!-- Sweet Alert -->
    <script src="{{ asset('js/plugin/sweetalert/sweetalert.min.js') }}"></script>


    <!-- Atlantis DEMO methods, don't include it in your project! -->
    <script src="{{ asset('js/setting-demo.js') }}"></script>
    <script src="{{ asset('js/demo.js') }}"></script>
    @stack('scripts')




</body>

</html>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'AVE')</title>
    <link rel="icon" href="{{ asset('img/icon.png') }}" type="image/x-icon">
    <script src="{{ asset('js/plugin/webfont/webfont.min.js') }}"></script>
    <script>
        WebFont.load({
            google: { families: ['Lato:300,400,700,900'] },
            custom: {
                families: ['Flaticon', 'Font Awesome 5 Solid', 'Font Awesome 5 Regular', 'Font Awesome 5 Brands', 'simple-line-icons'],
                urls: ["{{ asset('css/fonts.min.css') }}"]
            }
        });
    </script>
    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/atlantis.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/login.css') }}">
    @stack('styles')
</head>
<body>
    <div class="wrapper overlay-sidebar ave-global">
        @include('layouts.navegacion')
        <div class="main-panel d-flex flex-column">
            <main class="container flex-grow-1">@yield('content')</main>
            <footer class="footer"><div class="container-fluid"><div class="copyright ml-auto">{{ date('Y') }} — AVE — Todos los derechos reservados</div></div></footer>
        </div>
    </div>
    @include('layouts.scripts_navegacion')
</body>
</html>

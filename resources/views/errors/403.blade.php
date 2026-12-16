<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso denegado | AVE</title>
</head>
<body>
    <h1>Acceso denegado</h1>
    <p>{{ $exception->getMessage() ?: 'No tenés permisos para acceder a este recurso.' }}</p>

    @auth
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Cerrar sesión</button>
        </form>
    @else
        <a href="{{ route('login') }}">Volver al inicio de sesión</a>
    @endauth
</body>
</html>

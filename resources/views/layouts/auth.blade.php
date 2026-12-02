<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · DIALAB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="{{ asset('css/dialab.css') }}" rel="stylesheet">
</head>
<body class="dialab-auth">
    <main class="auth-frame">
        <div class="auth-brand">
            <span class="dialab-mark" aria-hidden="true"><i class="bi bi-activity"></i></span>
            <strong>DIALAB</strong>
            <p>Sistema de Información de Laboratorio</p>
        </div>
        <section class="auth-form" aria-labelledby="auth-title">
            <h1 id="auth-title">@yield('title')</h1>
            <p class="text-muted mb-4">@yield('description')</p>

            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('form')
        </section>
    </main>
</body>
</html>

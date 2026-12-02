@extends('layouts.auth')
@section('title', 'Iniciar sesión')
@section('description', 'Ingresa con tu cuenta de DIALAB.')

@section('form')
    <form action="{{ route('login') }}" method="POST">
        @csrf
        <div class="mb-3">
            <label class="form-label" for="email">Correo electrónico</label>
            <input id="email" type="email" name="email" class="form-control" value="{{ old('email') }}" autocomplete="username" required autofocus>
        </div>
        <div class="mb-4">
            <label class="form-label" for="password">Contraseña</label>
            <input id="password" type="password" name="password" class="form-control" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-primary w-100 py-2">Iniciar sesión</button>
        <div class="text-center mt-3">
            <a href="{{ route('register') }}">Crear una cuenta de paciente</a>
        </div>
    </form>
@endsection

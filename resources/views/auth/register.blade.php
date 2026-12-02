@extends('layouts.auth')
@section('title', 'Crear cuenta de paciente')
@section('description', 'Regístrate para consultar tus resultados y gestionar citas.')

@section('form')
    <form action="{{ route('register') }}" method="POST">
        @csrf
        <div class="mb-3">
            <label class="form-label" for="name">Nombre completo</label>
            <input id="name" type="text" name="name" class="form-control" value="{{ old('name') }}" autocomplete="name" required autofocus>
        </div>
        <div class="mb-3">
            <label class="form-label" for="email">Correo electrónico</label>
            <input id="email" type="email" name="email" class="form-control" value="{{ old('email') }}" autocomplete="email" required>
        </div>
        <div class="mb-3">
            <label class="form-label" for="password">Contraseña</label>
            <input id="password" type="password" name="password" class="form-control" autocomplete="new-password" required>
        </div>
        <div class="mb-4">
            <label class="form-label" for="password-confirmation">Confirmar contraseña</label>
            <input id="password-confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" required>
        </div>
        <button type="submit" class="btn btn-primary w-100 py-2">Crear cuenta</button>
        <div class="text-center mt-3">
            <a href="{{ route('login') }}">Volver al inicio de sesión</a>
        </div>
    </form>
@endsection

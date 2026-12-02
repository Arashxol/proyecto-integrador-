<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Usuario Administrador
        User::firstOrCreate(['email' => 'admin@dialab.com'], [
            'name' => 'Admin DIALAB',
            'password' => Hash::make('password123'),
            'rol' => 'Administrador',
        ]);

        // Usuario Recepcionista
        User::firstOrCreate(['email' => 'recepcion@dialab.com'], [
            'name' => 'Recepción Centro',
            'password' => Hash::make('password123'),
            'rol' => 'Recepcionista',
        ]);

        // Usuario Bioquímico
        User::firstOrCreate(['email' => 'laboratorio@dialab.com'], [
            'name' => 'Dr. Bioquímico',
            'password' => Hash::make('password123'),
            'rol' => 'Bioquimico',
        ]);

        // Catálogo y datos de prueba
        $this->call([
            AnalisisSeeder::class,
            PacienteSeeder::class,
            OrdenSeeder::class,
            MLSeeder::class,
        ]);
    }
}
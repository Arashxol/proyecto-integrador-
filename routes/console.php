<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Libraries\RevisionClinica;
use App\Models\TipoAnalisis;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('laboratorio:catalogo-vhc {alt} {ast} {bilirrubina} {anti} {arn}', function () {
    $precios = collect(['alt', 'ast', 'bilirrubina', 'anti', 'arn'])
        ->map(fn ($argumento) => $this->argument($argumento));
    if ($precios->contains(fn ($precio) => !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $precio))) {
        $this->error('Indica cada precio en bolivianos, con hasta dos decimales.');

        return 1;
    }

    $catalogo = [
        ['ALT (TGP)', 'Bioquímica', 'U/L'],
        ['AST (TGO)', 'Bioquímica', 'U/L'],
        ['Bilirrubina total', 'Bioquímica', 'mg/dL'],
        [RevisionClinica::ANTICUERPOS, 'Inmunología', 'No reactivo'],
        [RevisionClinica::ARN, 'Biología molecular', 'No detectado'],
    ];

    DB::transaction(function () use ($catalogo, $precios) {
        foreach ($catalogo as $indice => [$nombre, $categoria, $referencia]) {
            TipoAnalisis::firstOrCreate(['nombre' => $nombre], [
                'categoria' => $categoria,
                'precio' => $precios[$indice],
                'valores_referencia' => $referencia,
            ]);
        }
    });
    $this->info('Catálogo de hepatitis C disponible.');

    return 0;
})->purpose('Registra los análisis del perfil hepático y las pruebas de hepatitis C.');

<?php
require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Qa\QATestController;
use Qa\QaEjecucion;
use Qa\QaResultado;
use Illuminate\Http\Request;

$c = new QATestController();
$r = $c->ejecutar(new Request(['email' => 'qa_test@outlook.com', 'tipo' => 'funcional', 'suite' => 'smoke_funcional']));
$j = json_decode($r->getContent(), true);
echo "HTTP=" . $r->getStatusCode() . " exit=" . ($j['exito'] ?? '?') . " enviado=" . var_export($j['enviado'] ?? null, true) . "\n";
$e = QaEjecucion::latest()->first();
echo "ultima exec id=" . ($e?->id ?? 'NONE') . " suite=" . ($e?->suite_label ?? '') . " pass=" . ($e?->pass ?? '') . "\n";
echo "resultados=" . ($e ? QaResultado::where('ejecucion_id', $e->id)->count() : 0) . "\n";

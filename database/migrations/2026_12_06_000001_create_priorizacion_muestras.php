<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('muestras', function (Blueprint $table) {
            $table->dateTime('fecha_recepcion')->nullable();
            $table->json('datos_priorizacion')->nullable();
        });

        Schema::create('priorizacion_configuracion', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->default(1);
            $table->json('parametros');
            $table->timestamps();
        });
        DB::table('priorizacion_configuracion')->insert([
            'id' => 1, 'parametros' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::create('priorizacion_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('muestra_id')->constrained('muestras')->cascadeOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('anterior', 15)->nullable();
            $table->string('nueva', 15)->nullable();
            $table->text('motivo');
            $table->dateTime('vence_en')->nullable();
            $table->dateTime('registrado_en');
            $table->index(['muestra_id', 'id']);
        });

        Schema::create('priorizacion_evaluaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('muestra_id')->constrained('muestras')->cascadeOnDelete();
            $table->unsignedInteger('version_configuracion');
            $table->string('estado', 15);
            $table->string('calculada', 15)->nullable();
            $table->string('efectiva', 15)->nullable();
            $table->unsignedTinyInteger('nivel')->nullable();
            $table->char('huella', 64);
            $table->dateTime('evaluado_en');
            $table->dateTime('verificado_en')->nullable();
            $table->dateTime('manual_vence_en')->nullable();
            $table->json('traza');
            $table->index(['muestra_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('priorizacion_evaluaciones');
        Schema::dropIfExists('priorizacion_cambios');
        Schema::dropIfExists('priorizacion_configuracion');
        Schema::table('muestras', function (Blueprint $table) {
            $table->dropColumn(['fecha_recepcion', 'datos_priorizacion']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('qa_resultados', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ejecucion_id')->index();
            $table->string('caso_id');
            $table->string('nombre');
            $table->string('estado')->default('NOT RUN');
            $table->unsignedInteger('duracion_ms')->default(0);
            $table->text('observacion')->nullable();
            $table->timestamps();
            $table->foreign('ejecucion_id')->references('id')->on('qa_ejecuciones')->cascadeOnDelete();
        });
    }

    public function down()
    {
        Schema::dropIfExists('qa_resultados');
    }
};

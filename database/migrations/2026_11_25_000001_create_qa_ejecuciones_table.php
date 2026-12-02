<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('qa_ejecuciones', function (Blueprint $table) {
            $table->id();
            $table->string('suite_key')->index();
            $table->string('suite_label');
            $table->string('tipo')->default('Funcional');
            $table->string('ambiente')->nullable();
            $table->string('email')->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('pass')->default(0);
            $table->unsignedInteger('fail')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('not_run')->default(0);
            $table->decimal('pct_exito', 5, 2)->default(0);
            $table->string('inicio')->nullable();
            $table->string('fin')->nullable();
            $table->unsignedInteger('duracion')->default(0);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('qa_ejecuciones');
    }
};

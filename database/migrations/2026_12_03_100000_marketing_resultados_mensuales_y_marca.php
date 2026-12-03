<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Resultados que Marketing carga a mano cada mes por red social (reemplazan a las estadísticas importadas)
        Schema::create('mkt_resultados_mensuales', function (Blueprint $table) {
            $table->id();
            $table->string('red', 20);
            $table->date('mes'); // primer día del mes
            $table->unsignedInteger('seguidores')->nullable();
            $table->unsignedInteger('alcance')->nullable();
            $table->unsignedInteger('interacciones')->nullable();
            $table->unsignedInteger('reproducciones')->nullable();
            $table->unsignedInteger('publicaciones')->nullable();
            $table->unsignedInteger('consultas')->nullable();
            $table->text('observaciones')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['red', 'mes']);
        });

        // Biblioteca de identidad corporativa: manual de marca y logotipos (archivos privados)
        Schema::create('mkt_recursos_marca', function (Blueprint $table) {
            $table->id();
            $table->string('categoria', 20); // manual | logotipos
            $table->string('titulo', 150);
            $table->string('version', 40)->nullable();
            $table->string('formato', 10)->nullable();
            $table->string('ruta');
            $table->string('nombre_original');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('tamano')->default(0);
            $table->text('notas')->nullable();
            $table->boolean('vigente')->default(true); // la versión más reciente de cada título
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['categoria', 'titulo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mkt_recursos_marca');
        Schema::dropIfExists('mkt_resultados_mensuales');
    }
};

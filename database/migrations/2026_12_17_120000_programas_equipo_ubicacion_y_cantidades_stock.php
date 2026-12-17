<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Programas: distrito y provincia de la dirección
        Schema::table('cronograma_eventos', function (Blueprint $t) {
            $t->string('distrito', 80)->nullable()->after('direccion');
            $t->string('provincia', 80)->nullable()->after('distrito');
        });

        // Programas: trabajadores que el responsable tiene a su cargo en esa actividad
        Schema::create('cronograma_evento_equipo', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cronograma_evento_id')->constrained('cronograma_eventos')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['cronograma_evento_id', 'user_id']);
        });

        // Lista administrable de cantidades para buscar productos por stock exacto
        Schema::create('opciones_stock', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('cantidad')->unique();
            $t->timestamps();
        });
        foreach ([0, 1, 2, 3, 4, 5, 10, 20, 50] as $n) {
            DB::table('opciones_stock')->insert(['cantidad' => $n, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opciones_stock');
        Schema::dropIfExists('cronograma_evento_equipo');
        Schema::table('cronograma_eventos', fn (Blueprint $t) => $t->dropColumn(['distrito', 'provincia']));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Trabajadores que no están en el sistema: solo se guarda su nombre
        Schema::table('cronograma_eventos', function (Blueprint $t) {
            $t->json('equipo_otros')->nullable()->after('provincia');
        });
    }

    public function down(): void
    {
        Schema::table('cronograma_eventos', fn (Blueprint $t) => $t->dropColumn('equipo_otros'));
    }
};

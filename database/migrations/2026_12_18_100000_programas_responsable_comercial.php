<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cada programa lleva dos responsables: responsable_id queda como Área Operativa
        Schema::table('cronograma_eventos', function (Blueprint $t) {
            $t->foreignId('responsable_comercial_id')->nullable()->after('responsable_id')->constrained('users')->nullOnDelete();
        });

        // Los programas ya asignados a un Encargado de proyectos pasan al lado de Proyectos Comerciales
        $proyectos = DB::table('users')->join('roles', 'roles.id', '=', 'users.role_id')->where('roles.nombre', 'Encargado de proyectos')->pluck('users.id');
        DB::table('cronograma_eventos')->whereIn('responsable_id', $proyectos)
            ->update(['responsable_comercial_id' => DB::raw('responsable_id'), 'responsable_id' => null]);
    }

    public function down(): void
    {
        Schema::table('cronograma_eventos', fn (Blueprint $t) => $t->dropConstrainedForeignId('responsable_comercial_id'));
    }
};

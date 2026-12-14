<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/** Rol «Encargado de proyectos». De momento con accesos básicos; el detalle se ajustará cuando lo definan. */
return new class extends Migration {
    public function up(): void
    {
        Role::firstOrCreate(['nombre' => Role::PROYECTOS], ['descripcion' => Role::DESCRIPCIONES[Role::PROYECTOS]]);
    }

    public function down(): void
    {
        $rol = Role::where('nombre', Role::PROYECTOS)->first();
        if ($rol && !$rol->users()->exists()) {
            $rol->delete();
        }
    }
};

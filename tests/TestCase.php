<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Los dos responsables que exige un programa; lo que la prueba envíe explícitamente tiene prioridad. */
    protected function responsablesPrograma(): array
    {
        $de = fn (string $rol) => \App\Models\User::factory()->create(['role_id' => \App\Models\Role::firstOrCreate(['nombre' => $rol])->id, 'estado' => 'activo'])->id;

        return ['responsable_id' => $de('Operaciones'), 'responsable_comercial_id' => $de('Encargado de proyectos')];
    }

    //
}

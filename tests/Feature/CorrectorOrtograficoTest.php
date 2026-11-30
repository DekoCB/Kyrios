<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El corrector ortográfico (español e inglés, el del navegador) se carga en todo el sistema. */
class CorrectorOrtograficoTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => 'Administración'])->id, 'estado' => 'activo']);
    }

    public function test_las_pantallas_del_sistema_cargan_el_corrector(): void
    {
        $this->actingAs($this->admin());

        foreach (['users.index', 'clientes.index', 'marketing.dashboard'] as $ruta) {
            $this->get(route($ruta))->assertOk()->assertSee('data-sin-corrector', false)->assertSee('.spellcheck', false);
        }
    }

    public function test_el_idioma_de_la_pagina_es_espanol(): void
    {
        $this->actingAs($this->admin())->get(route('users.index'))->assertSee('<html lang="es"', false);
    }
}

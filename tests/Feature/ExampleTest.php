<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * La raíz del sitio muestra la página de inicio pública, con acceso al login.
     */
    public function test_la_raiz_muestra_la_landing(): void
    {
        $this->get('/')->assertOk()->assertSee('kyrios', false)->assertSee(route('login'), false);
    }
}

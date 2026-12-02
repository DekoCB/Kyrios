<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\Producto;
use App\Models\ProductoImagen;
use App\Models\ProductoVariante;
use App\Models\Role;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\CotizacionService;
use App\Support\LineaProforma;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Proforma: especificaciones e imágenes editables por línea y ajustes del diseño (Sres./Atn., líneas, sin tipo de cambio). */
class ProformaLineasPersonalizadasTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Almacen $almacen;
    private Cliente $cliente;
    private ProductoVariante $v1;
    private ProductoVariante $v2;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->admin = User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => 'Administración'])->id, 'estado' => 'activo']);
        $this->almacen = Almacen::create(['codigo' => 'ALM-A', 'nombre' => 'Local A', 'tipo' => 'tienda', 'estado' => 'activo']);
        Sucursal::create(['codigo' => 'SUC-A', 'nombre' => 'Sucursal A', 'tipo' => 'tienda', 'almacen_id' => $this->almacen->id, 'estado' => 'activo']);
        $cat = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        foreach (['v1' => ['Ring', '0001'], 'v2' => ['Frame', '0002']] as $prop => [$nombre, $n]) {
            $p = Producto::create(['codigo' => "KY-LU2501-{$n}", 'nombre' => $nombre, 'categoria_id' => $cat->id, 'tipo_inventario' => 'cantidad', 'stock_minimo' => 0, 'stock_maximo' => 100, 'estado' => 'activo']);
            $this->{$prop} = ProductoVariante::create(['producto_id' => $p->id, 'sku' => "KY-{$n}", 'codigo_kyrios' => "KY-LU2501-{$n}", 'estado' => 'activo']);
        }
        $this->cliente = Cliente::create(['tipo_documento' => 'DNI', 'numero_documento' => '12345678', 'nombre' => 'Estudio Tanaka', 'contacto' => 'Erik Tanaka', 'estado' => 'activo']);
        $this->actingAs($this->admin);
    }

    protected function cotizacion(): Cotizacion
    {
        return app(CotizacionService::class)->crear([
            'user_id' => $this->admin->id, 'cliente_id' => $this->cliente->id, 'almacen_id' => $this->almacen->id, 'formato' => 'simple', 'referencia' => 'SUMINISTRO',
        ], [
            ['producto_id' => $this->v1->producto_id, 'variante_id' => $this->v1->id, 'cantidad' => 1, 'precio_unitario' => 118, 'incluye_igv' => true],
            ['producto_id' => $this->v2->producto_id, 'variante_id' => $this->v2->id, 'cantidad' => 2, 'precio_unitario' => 59, 'incluye_igv' => true],
        ]);
    }

    protected function imagen(ProductoVariante $v, string $nombre = 'a.png'): ProductoImagen
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Storage::disk('public')->put("productos/{$nombre}", $png);

        return ProductoImagen::create(['producto_id' => $v->producto_id, 'variante_id' => $v->id, 'ruta' => "productos/{$nombre}", 'orden' => ProductoImagen::where('variante_id', $v->id)->count() + 1, 'es_principal' => !ProductoImagen::where('variante_id', $v->id)->exists()]);
    }

    private function url(Cotizacion $c, $detalle): string
    {
        return route('cotizaciones.lineas.personalizar', [$c, $detalle]);
    }

    public function test_guardar_especificaciones_propias_de_una_linea(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles->first();

        $this->post($this->url($c, $d), ['especificaciones' => [['k' => 'Acabado', 'v' => 'gris'], ['k' => '', 'v' => 'vacía'], ['k' => 'Potencia', 'v' => '75 W']]])->assertSessionHasNoErrors();

        $this->assertSame([['k' => 'Acabado', 'v' => 'gris'], ['k' => 'Potencia', 'v' => '75 W']], $d->fresh()->especificaciones);
        $this->assertSame(['Acabado' => 'gris', 'Potencia' => '75 W'], LineaProforma::especificaciones($d->fresh()));
        $this->assertNull($c->detalles->last()->fresh()->especificaciones, 'las otras líneas no cambian');
    }

    public function test_sin_editar_salen_las_automaticas_del_producto(): void
    {
        $d = $this->cotizacion()->detalles->first();

        $this->assertNull($d->especificaciones);
        $this->assertSame(LineaProforma::especificacionesAutomaticas($d), LineaProforma::especificaciones($d));
    }

    public function test_se_puede_dejar_una_linea_sin_especificaciones(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles->first();

        $this->post($this->url($c, $d), ['especificaciones' => []]);

        $this->assertSame([], LineaProforma::especificaciones($d->fresh()));
    }

    public function test_elegir_y_ordenar_imagenes_del_producto(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles->first();
        $a = $this->imagen($this->v1, 'a.png');
        $b = $this->imagen($this->v1, 'b.png');

        $this->post($this->url($c, $d), ['imagenes' => ["id:{$b->id}", "id:{$a->id}"]])->assertSessionHasNoErrors();

        $this->assertSame([['id' => $b->id], ['id' => $a->id]], $d->fresh()->imagenes);
        $this->assertCount(2, LineaProforma::fotos($d->fresh()));
    }

    public function test_una_imagen_de_otro_producto_no_se_acepta(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles->first();
        $ajena = $this->imagen($this->v2, 'ajena.png');

        $this->post($this->url($c, $d), ['imagenes' => ["id:{$ajena->id}", 'ruta:../../.env']]);

        $this->assertSame([], $d->fresh()->imagenes, 'ni la imagen de otro producto ni una ruta inventada');
    }

    public function test_subir_una_imagen_propia_y_quitarla_despues(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles->first();
        $foto = UploadedFile::fake()->image('obra.png', 80, 80);

        $this->post($this->url($c, $d), ['nuevas' => [$foto], 'imagenes' => ['nueva:0']])->assertSessionHasNoErrors();

        $ruta = $d->fresh()->imagenes[0]['ruta'];
        $this->assertStringStartsWith('cotizaciones/lineas/', $ruta);
        Storage::disk('public')->assertExists($ruta);
        $this->assertCount(1, LineaProforma::fotos($d->fresh()));

        $this->post($this->url($c, $d), ['imagenes' => []]);
        Storage::disk('public')->assertMissing($ruta);
    }

    public function test_restablecer_vuelve_a_lo_automatico_y_borra_lo_subido(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles->first();
        $this->post($this->url($c, $d), ['especificaciones' => [['k' => 'A', 'v' => 'b']], 'nuevas' => [UploadedFile::fake()->image('x.png')], 'imagenes' => ['nueva:0']]);
        $ruta = $d->fresh()->imagenes[0]['ruta'];

        $this->post($this->url($c, $d), ['restablecer' => 1])->assertSessionHas('success');

        $this->assertNull($d->fresh()->especificaciones);
        $this->assertNull($d->fresh()->imagenes);
        Storage::disk('public')->assertMissing($ruta);
    }

    public function test_limites_de_especificaciones_e_imagenes(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles->first();

        $this->post($this->url($c, $d), ['imagenes' => ['id:1', 'id:2', 'id:3', 'id:4']])->assertSessionHasErrors('imagenes');
        $this->post($this->url($c, $d), ['especificaciones' => array_fill(0, 31, ['k' => 'a', 'v' => 'b'])])->assertSessionHasErrors('especificaciones');
        $this->post($this->url($c, $d), ['nuevas' => [UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('nuevas.0');
    }

    public function test_solo_administracion_y_ventas_y_el_vendedor_solo_en_sus_cotizaciones(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles->first();
        $datos = ['especificaciones' => [['k' => 'A', 'v' => 'b']]];

        $this->actingAs(User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => 'Contador'])->id, 'estado' => 'activo']))->post($this->url($c, $d), $datos)->assertForbidden();
        $vendedor = User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => 'Ventas'])->id, 'estado' => 'activo']);
        $this->actingAs($vendedor)->post($this->url($c, $d), $datos)->assertForbidden();

        $c->update(['user_id' => $vendedor->id]);
        $this->post($this->url($c, $d), $datos)->assertSessionHasNoErrors();
        $this->assertNotNull($d->fresh()->especificaciones);
    }

    public function test_una_linea_de_otra_cotizacion_no_se_toca(): void
    {
        $c = $this->cotizacion();
        $otra = $this->cotizacion();

        $this->post($this->url($c, $otra->detalles->first()), ['especificaciones' => []])->assertNotFound();
    }

    public function test_una_cotizacion_anulada_ya_no_se_personaliza(): void
    {
        $c = $this->cotizacion();
        $c->update(['estado' => 'anulada']);

        $this->post($this->url($c, $c->detalles->first()), ['especificaciones' => []])->assertSessionHas('error');

        $this->assertNull($c->detalles->first()->fresh()->especificaciones);
    }

    public function test_al_editar_la_cotizacion_se_conserva_lo_personalizado(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles->first();
        $this->post($this->url($c, $d), ['especificaciones' => [['k' => 'Acabado', 'v' => 'gris']]]);

        app(CotizacionService::class)->actualizar($c, ['cliente_id' => $this->cliente->id, 'almacen_id' => $this->almacen->id], [
            ['producto_id' => $this->v1->producto_id, 'variante_id' => $this->v1->id, 'cantidad' => 5, 'precio_unitario' => 118, 'incluye_igv' => true],
        ]);

        $nueva = $c->fresh()->detalles->first();
        $this->assertSame(5, $nueva->cantidad);
        $this->assertSame([['k' => 'Acabado', 'v' => 'gris']], $nueva->especificaciones);
    }

    public function test_la_copia_de_la_cotizacion_conserva_lo_personalizado(): void
    {
        $c = $this->cotizacion();
        $this->post($this->url($c, $c->detalles->first()), ['especificaciones' => [['k' => 'Acabado', 'v' => 'gris']]]);

        $copia = app(CotizacionService::class)->duplicar($c->fresh(['detalles']), $this->admin);

        $this->assertSame([['k' => 'Acabado', 'v' => 'gris']], $copia->detalles()->orderBy('id')->first()->especificaciones);
        $this->assertNull($copia->detalles()->orderBy('id')->get()->last()->especificaciones);
    }

    public function test_la_pagina_de_la_cotizacion_ofrece_personalizar_cada_linea(): void
    {
        $c = $this->cotizacion();

        $this->get(route('cotizaciones.show', $c))->assertOk()
            ->assertSee('Anexo de imágenes de la proforma')->assertSee('Añadir más especificaciones')->assertSee('FICHA TÉCNICA')
            ->assertSee('anexo-L01', false)->assertSee('anexoLinea', false);
    }

    public function test_la_ficha_tecnica_de_una_sola_linea_y_su_validacion(): void
    {
        $c = $this->cotizacion();
        $linea = $c->detalles()->orderBy('id')->first();

        $this->get(route('cotizaciones.ficha-tecnica', [$c, 'linea' => $linea->id]))->assertOk();
        $this->get(route('cotizaciones.ficha-tecnica', [$c, 'linea' => 999999]))->assertNotFound();
    }

    public function test_la_ficha_tecnica_lleva_las_especificaciones_y_las_imagenes_editadas_de_la_linea(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles()->orderBy('id')->first();
        $this->post($this->url($c, $d), ['especificaciones' => [['k' => 'Acabado', 'v' => 'dorado cepillado'], ['k' => 'Garantía', 'v' => '5 años']], 'con_imagenes' => 1, 'imagenes' => []]);

        $c = $c->fresh()->load(['cliente', 'detalles.producto.imagenes', 'detalles.producto.tipoProducto', 'detalles.producto.tipoLuminaria', 'detalles.variante.color', 'detalles.variante.imagenPrincipal']);
        $html = view('pdf.ficha-tecnica-cotizacion', ['cotizacion' => $c, 'empresa' => new \App\Models\Empresa(['razon_social' => 'KYRIOS', 'ruc' => '1', 'email' => 'a@b.pe', 'web' => 'www.kyrios.com.pe'])])->render();

        $this->assertStringContainsString('dorado cepillado', $html);
        $this->assertStringContainsString('5 años', $html);
        $this->assertStringContainsString('Sin foto', $html, 'sin imágenes elegidas la ficha no inventa fotos');
    }

    public function test_la_tabla_cierra_con_una_fila_vacia_y_no_empieza_con_ella(): void
    {
        $html = $this->htmlProforma($this->cotizacion());

        $this->assertSame(1, substr_count($html, 'class="vacia"'));
        $this->assertGreaterThan(strpos($html, 'class="vacia"'), strpos($html, 'class="foto"') ?: PHP_INT_MAX);
        $this->assertLessThan(strpos($html, 'class="vacia"'), strpos($html, '<td class="c">1</td>'));
    }

    private function htmlProforma(Cotizacion $c, bool $dolares = true): string
    {
        $c->load(['cliente', 'vendedor', 'detalles.producto', 'detalles.variante']);
        $empresa = new \App\Models\Empresa(['razon_social' => 'KYRIOS LUCES S.A.C', 'ruc' => '20606247746', 'email' => 'a@b.pe', 'web' => 'www.kyrios.com.pe']);
        $doc = (object) ['numero' => 'IL-00001/26', 'fecha' => $c->fecha, 'cliente' => $c->cliente, 'referencia' => 'SUMINISTRO', 'asesor' => 'Ana', 'formato' => 'simple', 'detalles' => $c->detalles, 'notas' => null];

        return view('pdf.proforma', ['doc' => $doc, 'empresa' => $empresa, 'enDolares' => $dolares, 'tc' => 3.4])->render();
    }

    public function test_la_proforma_lleva_sres_y_atn_sin_tipo_de_cambio_ni_logo_por_producto(): void
    {
        $html = $this->htmlProforma($this->cotizacion());

        $this->assertStringContainsString('<b>Sres.</b> ESTUDIO TANAKA', $html);
        $this->assertStringContainsString('<b>Atn.</b> ERIK TANAKA', $html);
        $this->assertStringNotContainsString('Tipo de cambio de referencia', $html);
        $this->assertStringNotContainsString('class="marca"', $html);
        $this->assertStringContainsString('h2.anexo { font-size: 12pt; margin: 0 0 1mm; text-align: center; }', $html);
    }

    public function test_sin_contacto_no_sale_la_linea_atn(): void
    {
        $this->cliente->update(['contacto' => null]);

        $this->assertStringNotContainsString('Atn.', $this->htmlProforma($this->cotizacion()));
    }

    public function test_la_proforma_imprime_las_especificaciones_editadas(): void
    {
        $c = $this->cotizacion();
        $this->post($this->url($c, $c->detalles->first()), ['especificaciones' => [['k' => 'Acabado', 'v' => 'dorado mate']]]);

        $html = $this->htmlProforma($c->fresh());

        $this->assertStringContainsString('Acabado: dorado mate', $html);
    }

    public function test_el_pdf_de_la_proforma_se_genera(): void
    {
        $c = $this->cotizacion();
        $this->post($this->url($c, $c->detalles->first()), ['especificaciones' => [['k' => 'Acabado', 'v' => 'gris']]]);

        $r = $this->get(route('cotizaciones.pdf', $c))->assertOk();

        $this->assertStringStartsWith('%PDF', $r->getContent());
    }

    public function test_guardar_solo_las_especificaciones_no_toca_las_imagenes_y_al_reves(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles->first();
        $a = $this->imagen($this->v1, 'a.png');

        $this->post($this->url($c, $d), ['especificaciones' => [['k' => 'A', 'v' => 'b']]]);
        $this->assertNull($d->fresh()->imagenes, 'las imágenes siguen automáticas');
        $this->assertCount(1, LineaProforma::fotos($d->fresh()));

        $this->post($this->url($c, $d), ['imagenes' => ["id:{$a->id}"]]);
        $this->assertSame([['k' => 'A', 'v' => 'b']], $d->fresh()->especificaciones, 'las especificaciones siguen igual');
    }

    public function test_el_editor_puede_dejar_las_listas_vacias(): void
    {
        $c = $this->cotizacion();
        $d = $c->detalles->first();
        $this->imagen($this->v1, 'a.png');

        $this->post($this->url($c, $d), ['con_especificaciones' => 1, 'con_imagenes' => 1]);

        $this->assertSame([], $d->fresh()->especificaciones);
        $this->assertSame([], $d->fresh()->imagenes);
        $this->assertCount(0, LineaProforma::fotos($d->fresh()));
    }
}

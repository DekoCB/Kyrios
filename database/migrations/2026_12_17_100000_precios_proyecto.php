<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Porcentajes base del cálculo de precios de proyecto (una sola fila)
        Schema::create('precios_proyecto_config', function (Blueprint $t) {
            $t->id();
            $t->decimal('factor_euro', 6, 3)->default(1.3);       // euro → dólar, solo proveedores europeos
            $t->decimal('factor_margen', 6, 2)->default(2);       // multiplicador por defecto (mínimo 1)
            $t->decimal('descuento', 5, 2)->default(10);          // % descuento / comisión por defecto
            $t->decimal('descuento_max', 5, 2)->default(30);      // tope del descuento
            $t->decimal('comision', 5, 2)->default(10);           // % comisión del vendedor sobre la venta sin IGV
            $t->decimal('nacionalizacion', 5, 2)->default(30);    // % sobre la compra
            $t->decimal('nacionalizacion_min', 5, 2)->default(25);
            $t->decimal('nacionalizacion_max', 5, 2)->default(30);
            $t->timestamps();
        });

        Schema::table('cotizaciones', function (Blueprint $t) {
            $t->string('lista_precios', 10)->default('lista')->after('estado')->index();
            $t->json('proyecto_calculo')->nullable()->after('lista_precios');
        });
        Schema::table('ventas', function (Blueprint $t) {
            $t->string('lista_precios', 10)->default('lista')->index();
        });
    }

    public function down(): void
    {
        Schema::table('ventas', fn (Blueprint $t) => $t->dropColumn('lista_precios'));
        Schema::table('cotizaciones', fn (Blueprint $t) => $t->dropColumn(['lista_precios', 'proyecto_calculo']));
        Schema::dropIfExists('precios_proyecto_config');
    }
};

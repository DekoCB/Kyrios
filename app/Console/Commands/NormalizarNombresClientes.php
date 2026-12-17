<?php

namespace App\Console\Commands;

use App\Models\Cliente;
use App\Support\NombrePropio;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Deja los nombres ordinarios (no razones sociales) y contactos de los clientes ya registrados con solo la inicial de cada palabra en mayúscula. */
class NormalizarNombresClientes extends Command
{
    protected $signature = 'clientes:normalizar-nombres {--aplicar : Guardar los cambios (sin esto solo se simula)}';

    protected $description = 'Pone en formato «Nombre Propio» los nombres y contactos de los clientes (simula salvo que se use --aplicar)';

    public function handle(): int
    {
        $cambios = 0;
        $muestra = [];
        Cliente::query()->orderBy('id')->chunkById(500, function ($lote) use (&$cambios, &$muestra) {
            foreach ($lote as $c) {
                $nuevo = [];
                foreach (['nombre', 'contacto'] as $campo) {
                    $actual = $c->getRawOriginal($campo);
                    if ($actual === null || $actual === '') {
                        continue;
                    }
                    $f = $campo === 'nombre' ? NombrePropio::nombreCliente($actual, $c->getRawOriginal('numero_documento')) : NombrePropio::formatear($actual);
                    if ($f !== null && $f !== $actual) {
                        $nuevo[$campo] = $f;
                        if (count($muestra) < 25) {
                            $muestra[] = [$c->id, $campo, $actual, $f];
                        }
                    }
                }
                if ($nuevo) {
                    $cambios++;
                    if ($this->option('aplicar')) {
                        DB::table('clientes')->where('id', $c->id)->update($nuevo);
                    }
                }
            }
        });

        $this->table(['ID', 'Campo', 'Antes', 'Después'], $muestra);
        $this->info("{$cambios} cliente(s) " . ($this->option('aplicar') ? 'actualizados.' : 'cambiarían (simulación: use --aplicar para guardar).'));

        return self::SUCCESS;
    }
}

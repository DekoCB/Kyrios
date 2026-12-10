<?php

namespace App\Support;

use App\Models\TipoCambio;

/** Conversión entre dólares y soles con el tipo de cambio vigente. */
class Moneda
{
    public const USD = 'USD';
    public const PEN = 'PEN';

    /** Cookie con la moneda en que cada persona prefiere ver los montos de Finanzas. */
    public const COOKIE = 'moneda_finanzas';

    /** Pantallas de Finanzas (menú Finanzas, cuentas por pagar y reportes valorizados) donde se puede alternar la moneda. */
    public const RUTAS_FINANZAS = [
        'caja.*', 'admin.cajas.*', 'reportes.*', 'inventario.reportes.*',
        'centro-costos.*', 'cuentas-por-pagar.*', 'finanzas.*',
    ];

    public static function aSoles(float $monto, ?string $moneda, ?float $tc = null): float
    {
        return $moneda === self::USD ? round($monto * ($tc ?? TipoCambio::actual()), 2) : $monto;
    }

    public static function aDolares(float $monto, ?string $moneda, ?float $tc = null): float
    {
        return $moneda === self::USD ? $monto : round($monto / ($tc ?? TipoCambio::actual()), 2);
    }

    /** Moneda en que se muestran los montos de Finanzas: dólares salvo que la persona haya elegido soles. */
    public static function mostrada(): string
    {
        return request()->cookie(self::COOKIE) === self::PEN ? self::PEN : self::USD;
    }

    public static function simbolo(?string $moneda = null): string
    {
        return ($moneda ?? self::mostrada()) === self::USD ? 'US$' : 'S/';
    }

    /** Lo que vale un sol en la moneda mostrada (1 si son soles). Los montos de Finanzas se guardan en soles. */
    public static function factor(): float
    {
        return self::mostrada() === self::USD ? 1 / max(TipoCambio::actual(), 0.0001) : 1.0;
    }

    /** Un monto guardado en soles, ya convertido a la moneda mostrada. */
    public static function convertir(null|int|float|string $soles): float
    {
        return round((float) $soles * self::factor(), 4);
    }

    /** Un monto en soles, siempre en soles (la caja chica se maneja solo en soles): «S/ 1,234.56». */
    public static function soles(null|int|float|string $monto, int $decimales = 2): string
    {
        return 'S/ ' . number_format((float) $monto, $decimales);
    }

    /** Un monto guardado en soles con su símbolo, en la moneda mostrada: «US$ 1,234.56» o «S/ 4,567.89». */
    public static function fmt(null|int|float|string $soles, int $decimales = 2): string
    {
        return self::simbolo() . ' ' . number_format(self::convertir($soles), $decimales);
    }
}

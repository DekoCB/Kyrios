<?php

namespace App\Support;

/** Texto de condiciones comerciales de la cotización: la cuenta bancaria sale solo en la moneda elegida. */
class CondicionesCotizacion
{
    public const BASE = "Precios en soles (PEN) e incluyen IGV.\nLa disponibilidad está sujeta a stock al momento de confirmar la compra.\nForma de pago: contado o transferencia.";
    private const BANCO = "Banco INTERBANK, a nombre de KYRIOS LUCES S.A.C.:\n";
    public const SOLES = self::BANCO . "Cta. Cte. Soles S/ 2003007861603 · CCI 003-200-003007861603-31";
    public const DOLARES = self::BANCO . "Cta. Cte. Dólares US$ 2003007861610 · CCI 003-200-003007861610-36";
    private const AMBAS = self::BANCO . "Cta. Cte. Soles S/ 2003007861603 · CCI 003-200-003007861603-31\nCta. Cte. Dólares US$ 2003007861610 · CCI 003-200-003007861610-36";

    public static function porDefecto(string $moneda = 'PEN'): string
    {
        return self::BASE . "\n" . ($moneda === 'USD' ? self::DOLARES : self::SOLES);
    }

    /** Todos los textos que son «el de fábrica» (no se imprimen como nota en la proforma). */
    public static function defectos(): array
    {
        return [self::BASE, self::porDefecto('PEN'), self::porDefecto('USD'), self::BASE . "\n" . self::AMBAS];
    }

    /** Cambia la cuenta del texto por la de la moneda pedida (si el texto lleva la de fábrica); si no, lo deja igual. */
    public static function conCuenta(?string $texto, string $moneda): ?string
    {
        if (!filled($texto)) {
            return $texto;
        }
        $n = trim(str_replace("\r\n", "\n", $texto));
        $quiere = $moneda === 'USD' ? self::DOLARES : self::SOLES;
        foreach ([self::AMBAS, self::SOLES, self::DOLARES] as $bloque) {
            if (str_contains($n, $bloque)) {
                return str_replace($bloque, $quiere, $n);
            }
        }

        // Cotizaciones guardadas antes de que existiera la cuenta en el texto
        return $n === self::BASE ? $n . "\n" . $quiere : $texto;
    }
}

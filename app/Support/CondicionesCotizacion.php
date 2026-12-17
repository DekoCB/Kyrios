<?php

namespace App\Support;

/** Texto de condiciones comerciales de la cotización: la moneda y la cuenta bancaria salen solo en la moneda elegida. */
class CondicionesCotizacion
{
    public const LINEA_SOLES = "Precios en soles (PEN) e incluyen IGV.";
    public const LINEA_DOLARES = "Precios en dólares (US$) e incluyen IGV.";
    private const RESTO = "La disponibilidad está sujeta a stock al momento de confirmar la compra.\nForma de pago: contado o transferencia.";
    /** Texto de fábrica sin cuenta (el de las cotizaciones guardadas antes de que existiera la cuenta). */
    public const BASE = self::LINEA_SOLES . "\n" . self::RESTO;
    private const BANCO = "Banco INTERBANK, a nombre de KYRIOS LUCES S.A.C.:\n";
    public const SOLES = self::BANCO . "Cta. Cte. Soles S/ 2003007861603 · CCI 003-200-003007861603-31";
    public const DOLARES = self::BANCO . "Cta. Cte. Dólares US$ 2003007861610 · CCI 003-200-003007861610-36";
    private const AMBAS = self::BANCO . "Cta. Cte. Soles S/ 2003007861603 · CCI 003-200-003007861603-31\nCta. Cte. Dólares US$ 2003007861610 · CCI 003-200-003007861610-36";

    private static function linea(string $moneda): string
    {
        return $moneda === 'USD' ? self::LINEA_DOLARES : self::LINEA_SOLES;
    }

    public static function porDefecto(string $moneda = 'PEN'): string
    {
        return self::linea($moneda) . "\n" . self::RESTO . "\n" . ($moneda === 'USD' ? self::DOLARES : self::SOLES);
    }

    /** Todos los textos que son «el de fábrica» (no se imprimen como nota en la proforma). */
    public static function defectos(): array
    {
        $out = [];
        foreach ([self::LINEA_SOLES, self::LINEA_DOLARES] as $linea) {
            foreach (['', self::SOLES, self::DOLARES, self::AMBAS] as $cuenta) {
                $out[] = $linea . "\n" . self::RESTO . ($cuenta !== '' ? "\n" . $cuenta : '');
            }
        }

        return $out;
    }

    /** Cambia la moneda y la cuenta del texto por las de la moneda pedida (si el texto es el de fábrica); si no, lo deja igual. */
    public static function conCuenta(?string $texto, string $moneda): ?string
    {
        if (!filled($texto)) {
            return $texto;
        }
        $n = trim(str_replace("\r\n", "\n", $texto));
        $quiere = $moneda === 'USD' ? self::DOLARES : self::SOLES;
        foreach ([self::AMBAS, self::SOLES, self::DOLARES] as $bloque) {
            if (str_contains($n, $bloque)) {
                return self::conLinea(str_replace($bloque, $quiere, $n), $moneda);
            }
        }

        // Cotizaciones guardadas antes de que existiera la cuenta en el texto
        $base = self::conLinea($n, $moneda);
        return $n === self::BASE || $n === self::LINEA_DOLARES . "\n" . self::RESTO ? $base . "\n" . $quiere : $texto;
    }

    /** Cambia la primera línea («Precios en soles/dólares…») cuando el texto la lleva tal cual de fábrica. */
    private static function conLinea(string $texto, string $moneda): string
    {
        return str_starts_with($texto, self::LINEA_SOLES) || str_starts_with($texto, self::LINEA_DOLARES)
            ? self::linea($moneda) . substr($texto, strlen(str_starts_with($texto, self::LINEA_SOLES) ? self::LINEA_SOLES : self::LINEA_DOLARES))
            : $texto;
    }
}

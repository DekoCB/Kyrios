<?php

namespace App\Http\Controllers;

use App\Support\Moneda;
use Illuminate\Http\Request;

/** Guarda en qué moneda (dólares o soles) quiere ver cada persona los montos de Finanzas. */
class MonedaFinanzasController extends Controller
{
    public function __invoke(Request $request)
    {
        $moneda = $request->validate(['moneda' => 'required|in:' . Moneda::USD . ',' . Moneda::PEN])['moneda'];

        return back()->withCookie(cookie(Moneda::COOKIE, $moneda, 60 * 24 * 365));
    }
}

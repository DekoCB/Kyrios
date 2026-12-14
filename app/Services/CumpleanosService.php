<?php

namespace App\Services;

use App\Models\CalendarioRegistro;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AvisoSistema;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Cumpleaños del equipo (usuarios y fichas de colaborador) y de los clientes: calendario del dashboard y avisos
 * unos días antes. Los avisos se generan al abrir un dashboard y también con `alertas:fechas`, sin repetirse.
 */
class CumpleanosService
{
    /** Con cuántos días de anticipación avisa. */
    public const DIAS_ANTES = 2;

    public const EQUIPO = 'equipo';
    public const CLIENTES = 'clientes';

    /** Quién recibe el aviso del cumpleaños de un cliente. */
    public const ROLES_AVISO_CLIENTES = [Role::ADMINISTRACION, Role::MARKETING];
    public const ROLES_AVISO_EQUIPO = [Role::ADMINISTRACION, Role::CONTADOR, Role::LOGISTICA, Role::OPERACIONES, Role::MARKETING, Role::VENTAS, Role::PROYECTOS];

    /** Roles que pueden ver los cumpleaños de clientes (los mismos que ven la lista de clientes). */
    public const ROLES_VEN_CLIENTES = [Role::ADMINISTRACION, Role::CONTADOR, Role::MARKETING, Role::VENTAS];

    /**
     * Personas con cumpleaños, ya normalizadas: [tipo, id, nombre, nacimiento (Carbon), user_id].
     * Del equipo: usuarios activos con fecha y colaboradores activos con fecha que no tienen usuario con fecha propia.
     */
    public function personas(?string $tipo = null): Collection
    {
        $lista = collect();

        if ($tipo !== self::CLIENTES) {
            $conFecha = [];
            foreach (User::where('estado', 'activo')->whereNotNull('fecha_nacimiento')->get() as $u) {
                $conFecha[$u->id] = true;
                $lista->push(['tipo' => self::EQUIPO, 'id' => 'u' . $u->id, 'nombre' => $u->name, 'nacimiento' => $u->fecha_nacimiento, 'user_id' => $u->id]);
            }
            foreach (Empleado::where('estado', '!=', 'cesado')->whereNotNull('fecha_nacimiento')->get() as $e) {
                if ($e->user_id && isset($conFecha[$e->user_id])) {
                    continue;
                }
                $lista->push(['tipo' => self::EQUIPO, 'id' => 'e' . $e->id, 'nombre' => trim($e->nombres . ' ' . $e->apellidos), 'nacimiento' => $e->fecha_nacimiento, 'user_id' => $e->user_id]);
            }
        }

        if ($tipo !== self::EQUIPO) {
            foreach (Cliente::where('estado', 'activo')->whereNotNull('fecha_cumpleanos')->get(['id', 'nombre', 'contacto', 'fecha_cumpleanos', 'codigo']) as $c) {
                $lista->push(['tipo' => self::CLIENTES, 'id' => 'c' . $c->id, 'nombre' => $c->contacto ?: $c->nombre, 'nacimiento' => $c->fecha_cumpleanos, 'user_id' => null, 'cliente_id' => $c->id]);
            }
        }

        // Cumpleaños escritos libremente en el calendario (sin ficha): se omiten si la persona ya figura con ese nombre
        $conocidos = $lista->map(fn ($p) => $this->clave($p['nombre']))->all();
        foreach (CalendarioRegistro::whereIn('tipo', [CalendarioRegistro::CUMPLE_EQUIPO, CalendarioRegistro::CUMPLE_CLIENTE])->get() as $r) {
            $esEquipo = $r->tipo === CalendarioRegistro::CUMPLE_EQUIPO;
            if (($tipo === self::CLIENTES && $esEquipo) || ($tipo === self::EQUIPO && !$esEquipo) || in_array($this->clave($r->nombre), $conocidos, true)) {
                continue;
            }
            $lista->push(['tipo' => $esEquipo ? self::EQUIPO : self::CLIENTES, 'id' => 'r' . $r->id, 'nombre' => $r->nombre, 'nacimiento' => $r->fecha, 'user_id' => null, 'cliente_id' => null, 'registro_id' => $r->id]);
        }

        return $lista;
    }

    private function clave(string $nombre): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $nombre)));
    }

    /** Eventos importantes de la empresa de un mes, por día: [día => [registros]]. */
    public function eventosDelMes(int $anio, int $mes): array
    {
        $porDia = [];
        $desde = Carbon::create($anio, $mes, 1)->startOfMonth();
        foreach (CalendarioRegistro::where('tipo', CalendarioRegistro::EVENTO)->whereBetween('fecha', [$desde, $desde->copy()->endOfMonth()])->orderBy('hora')->get() as $e) {
            $porDia[$e->fecha->day][] = $e;
        }

        return $porDia;
    }

    /** Feriados de un mes, los nacionales y los añadidos a mano: [día => nombre]. */
    public function feriadosDelMes(int $anio, int $mes): array
    {
        $porDia = \App\Support\FeriadosPeru::delMes($anio, $mes);
        foreach ($this->feriadosPropios($anio) as $fecha => $nombre) {
            if ((int) substr($fecha, 5, 2) === $mes) {
                $dia = (int) substr($fecha, 8, 2);
                $porDia[$dia] = isset($porDia[$dia]) ? $porDia[$dia] . ' · ' . $nombre : $nombre;
            }
        }

        return $porDia;
    }

    /** Los feriados añadidos a mano que caen en $anio: «Y-m-d» => nombre (los anuales se repiten cada año). */
    private function feriadosPropios(int $anio): array
    {
        $lista = [];
        foreach (CalendarioRegistro::where('tipo', CalendarioRegistro::FERIADO)->orderBy('id')->get() as $r) {
            if (!$r->anual && $r->fecha->year !== $anio) {
                continue;
            }
            $fecha = $this->enAnio($r->fecha, $anio)->toDateString();
            $lista[$fecha] = isset($lista[$fecha]) ? $lista[$fecha] . ' · ' . $r->nombre : $r->nombre;
        }

        return $lista;
    }

    /**
     * Quita el cumpleaños que viene de una ficha («u5» usuario, «e3» colaborador, «c9» cliente): borra la fecha
     * de nacimiento de esa persona (y lo anotado a mano con su mismo nombre, para que no vuelva a aparecer).
     * Devuelve el nombre, o null si no se encontró.
     */
    public function quitarDeFicha(string $id): ?string
    {
        $persona = $this->personas()->firstWhere('id', $id);
        if (!$persona) {
            return null;
        }
        $numero = (int) substr($id, 1);
        match ($id[0]) {
            'u' => User::whereKey($numero)->update(['fecha_nacimiento' => null]) + Empleado::where('user_id', $numero)->update(['fecha_nacimiento' => null]),
            'e' => Empleado::whereKey($numero)->update(['fecha_nacimiento' => null]),
            'c' => Cliente::whereKey($numero)->update(['fecha_cumpleanos' => null]),
        };
        CalendarioRegistro::whereIn('tipo', [CalendarioRegistro::CUMPLE_EQUIPO, CalendarioRegistro::CUMPLE_CLIENTE])->get()
            ->filter(fn ($r) => $this->clave($r->nombre) === $this->clave($persona['nombre']))->each->delete();

        return $persona['nombre'];
    }

    /** Feriados y eventos de la empresa de los próximos $dias días (incluye hoy): [tipo (feriado|evento), nombre, fecha, faltan, hora]. */
    public function proximasFechas(int $dias = 7): array
    {
        $hoy = today();
        $fin = $hoy->copy()->addDays($dias);
        $lista = [];
        foreach (array_unique([$hoy->year, $fin->year]) as $anio) {
            foreach ([\App\Support\FeriadosPeru::delAnio($anio), $this->feriadosPropios($anio)] as $feriados) {
              foreach ($feriados as $fecha => $nombre) {
                $f = Carbon::parse($fecha);
                if ($f->betweenIncluded($hoy, $fin)) {
                    $lista[] = ['tipo' => 'feriado', 'nombre' => $nombre, 'fecha' => $f, 'faltan' => (int) $hoy->diffInDays($f, false), 'hora' => null];
                }
              }
            }
        }
        foreach (CalendarioRegistro::where('tipo', CalendarioRegistro::EVENTO)->whereBetween('fecha', [$hoy, $fin])->get() as $e) {
            $lista[] = ['tipo' => 'evento', 'nombre' => $e->nombre, 'fecha' => $e->fecha, 'faltan' => (int) $hoy->diffInDays($e->fecha, false), 'hora' => $e->hora_corta];
        }
        usort($lista, fn ($a, $b) => $a['faltan'] <=> $b['faltan'] ?: strcmp($a['nombre'], $b['nombre']));

        return $lista;
    }

    /** Fecha en que cae el cumpleaños dentro de $anio (el 29 de febrero se celebra el 28 en años no bisiestos). */
    public function enAnio(Carbon|Empleado $quien, int $anio): Carbon
    {
        $n = $quien instanceof Empleado ? $quien->fecha_nacimiento : $quien;
        $dia = ($n->month === 2 && $n->day === 29 && !Carbon::create($anio, 1, 1)->isLeapYear()) ? 28 : $n->day;

        return Carbon::create($anio, $n->month, $dia)->startOfDay();
    }

    /** Cumpleaños de un mes, agrupados por día: [día => [personas]]. */
    public function delMes(int $anio, int $mes, ?string $tipo = null): array
    {
        $porDia = [];
        foreach ($this->personas($tipo) as $p) {
            $f = $this->enAnio($p['nacimiento'], $anio);
            if ($f->month === $mes) {
                $porDia[$f->day][] = $p + ['fecha' => $f];
            }
        }
        ksort($porDia);

        return $porDia;
    }

    /** Cumpleaños desde hoy hasta dentro de $dias días, ordenados: cada ítem trae la persona, la fecha y los días que faltan. */
    public function proximos(int $dias = 7, ?string $tipo = null): array
    {
        $hoy = today();
        $lista = [];
        foreach ($this->personas($tipo) as $p) {
            foreach ([$hoy->year, $hoy->year + 1] as $anio) {
                $f = $this->enAnio($p['nacimiento'], $anio);
                $falta = (int) $hoy->diffInDays($f, false);
                if ($falta >= 0 && $falta <= $dias) {
                    $lista[] = $p + ['fecha' => $f, 'faltan' => $falta];
                    break;
                }
            }
        }
        usort($lista, fn ($a, $b) => $a['faltan'] <=> $b['faltan'] ?: strcmp($a['nombre'], $b['nombre']));

        return $lista;
    }

    /** Crea los avisos de los cumpleaños que están a DIAS_ANTES o menos (una sola vez por persona y año). Devuelve cuántos avisos nuevos. */
    public function avisar(): int
    {
        $creados = 0;
        foreach ($this->proximos(self::DIAS_ANTES) as $c) {
            $cuando = $c['faltan'] === 0 ? 'hoy' : ($c['faltan'] === 1 ? 'mañana' : 'en 2 días (' . $c['fecha']->format('d/m') . ')');
            $esCliente = $c['tipo'] === self::CLIENTES;
            $aviso = new AvisoSistema(
                clave: 'cumple:' . $c['id'] . ':' . $c['fecha']->year,
                titulo: ($esCliente ? 'Cumpleaños de cliente: ' : 'Cumpleaños de ') . $c['nombre'],
                mensaje: $c['nombre'] . ' cumple años ' . $cuando . ($esCliente ? '. Buen momento para saludarlo.' : '.'),
                url: $esCliente && !empty($c['cliente_id']) ? route('clientes.show', $c['cliente_id'], false) : '/dashboard',
                nivel: 'info',
            );
            // El propio cumpleañero no recibe el aviso de su cumpleaños
            $destinatarios = User::where('estado', 'activo')
                ->whereHas('role', fn ($q) => $q->whereIn('nombre', $esCliente ? self::ROLES_AVISO_CLIENTES : self::ROLES_AVISO_EQUIPO))
                ->when($c['user_id'], fn ($q) => $q->where('id', '!=', $c['user_id']))->get();
            $creados += app(AlertaService::class)->avisar([], $aviso, $destinatarios, unaVez: true);
        }

        return $creados;
    }
}

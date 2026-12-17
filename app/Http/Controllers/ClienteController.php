<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\OpcionCliente;
use App\Services\SunatService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Clientes a los que se vende: registro, ficha con su historial y exportación.
 */
class ClienteController extends Controller
{
    private function rol(): string
    {
        return auth()->user()->role->nombre ?? '';
    }

    /** Base que se está viendo: «comercial» (por defecto) o «completa». Filtrar por lista de difusión siempre mira la completa. */
    private function base(Request $request): string
    {
        return $request->input('base') === 'completa' || $this->listasPedidas($request) ? 'completa' : 'comercial';
    }

    private function consulta(Request $request)
    {
        return Cliente::query()
            ->when($this->base($request) === 'comercial', fn ($q) => $q->baseComercial())
            ->buscar($request->q)
            ->when($request->boolean('incompletos'), fn ($q) => $q->conDatosPorCompletar())
            ->when($request->tipo_documento === 'SIN', fn ($q) => $q->whereNull('numero_documento'))
            ->when($request->filled('tipo_documento') && $request->tipo_documento !== 'SIN', fn ($q) => $q->where('tipo_documento', $request->tipo_documento))
            ->when($request->filled('segmento'), fn ($q) => $q->where('segmento', $request->segmento))
            ->when($this->listasPedidas($request), fn ($q, $listas) => $q->enListas($listas))
            ->when($request->filled('estado'), fn ($q) => $q->where('estado', $request->estado))
            ->tap(function ($q) use ($request) {
                // Filtros de las listas editables; «__sin» trae a los clientes que no tienen ese dato
                foreach (array_keys(OpcionCliente::GRUPOS) as $campo) {
                    $valor = $request->input($campo);
                    if (!is_string($valor) || $valor === '') {
                        continue;
                    }
                    $valor === '__sin' ? $q->whereNull($campo) : $q->where($campo, $valor);
                }
            });
    }

    /** Regla de una lista editable: debe ser una opción activa (o el valor que el cliente ya tenía). */
    private function reglaOpcion(string $grupo, ?Cliente $cliente): array
    {
        return ['nullable', 'string', 'max:80', function (string $atributo, $valor, \Closure $fallar) use ($grupo, $cliente) {
            if ($valor !== null && $valor !== '' && !in_array($valor, OpcionCliente::paraSelect($grupo, $cliente?->{$grupo}), true)) {
                $fallar('Elija una opción de la lista.');
            }
        }];
    }

    /** Claves de lista de difusión pedidas en la URL (?lista=mama o ?listas[]=mama&listas[]=mujer), solo las válidas. */
    private function listasPedidas(Request $request): array
    {
        $pedidas = array_merge((array) $request->input('lista', []), (array) $request->input('listas', []));

        return array_values(array_unique(array_intersect(
            array_filter($pedidas, 'is_string'),
            array_keys(Cliente::LISTAS_DIFUSION)
        )));
    }

    /** Cuántos clientes hay en cada lista de difusión. */
    private function conteoListas(): array
    {
        $conteo = array_fill_keys(array_keys(Cliente::LISTAS_DIFUSION), 0);
        Cliente::whereNotNull('listas_difusion')->pluck('listas_difusion')->each(function ($listas) use (&$conteo) {
            foreach ((array) $listas as $clave) {
                if (isset($conteo[$clave])) {
                    $conteo[$clave]++;
                }
            }
        });

        return $conteo;
    }

    /** Sugerencias mientras se escribe en el buscador del listado (mismas reglas y mismo alcance que el listado). */
    public function sugerencias(Request $request): \Illuminate\Http\JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json([]);
        }

        return response()->json(
            \App\Support\Buscador::ordenar($this->consulta($request), $q, 'clientes.nombre')->orderBy('nombre')->limit(8)
                ->get(['id', 'codigo', 'nombre', 'contacto', 'tipo_documento', 'numero_documento', 'telefono', 'email'])
        );
    }

    public function index(Request $request)
    {
        $clientes = $this->consulta($request)
            ->withCount(['ventas' => fn ($q) => $q->whereNotIn('tipo_comprobante', Cliente::TIPOS_NOTA), 'cotizaciones'])
            ->conTotalComprado()
            // Con texto escrito, los que empiezan con él salen primero
            ->tap(fn ($q) => \App\Support\Buscador::ordenar($q, $request->q, 'clientes.nombre'))
            // Por ID de cliente (KYR001…): del más reciente al más antiguo, o al revés con ?orden=antiguo
            ->orderByRaw('CAST(SUBSTRING(codigo, 4) AS UNSIGNED) ' . ($request->input('orden') === 'antiguo' ? 'asc' : 'desc'))
            ->orderBy('id', $request->input('orden') === 'antiguo' ? 'asc' : 'desc')
            ->paginate(\App\Support\Paginacion::cantidad(20))
            ->withQueryString();

        $base = $this->base($request);
        $alcance = fn () => $base === 'comercial' ? Cliente::baseComercial() : Cliente::query();
        $stats = [
            'total'    => $alcance()->count(),
            'activos'  => $alcance()->where('estado', 'activo')->count(),
            'empresas' => $alcance()->where('tipo_documento', 'RUC')->count(),
            'personas' => $alcance()->whereIn('tipo_documento', ['DNI', 'CE'])->count(),
            'prospectos' => $alcance()->prospectos()->count(),
        ];
        $conteoBase = ['comercial' => Cliente::baseComercial()->count(), 'completa' => Cliente::count()];

        $canCreate = $this->rol() === 'Administración';
        $canEdit   = $canCreate;
        $canDelete = $this->rol() === 'Administración';

        $conteoListas = $this->conteoListas();

        return view('clientes.index', compact('clientes', 'stats', 'canCreate', 'canEdit', 'canDelete', 'conteoListas', 'base', 'conteoBase'));
    }

    public function create()
    {
        return view('clientes.create');
    }

    /** Reglas comunes de alta y edición; el formato del documento depende de su tipo. */
    private function reglas(?Cliente $cliente = null): array
    {
        return [
            // Sin documento = prospecto; se completa cuando el cliente lo entregue.
            'tipo_documento'   => 'nullable|required_with:numero_documento|in:DNI,RUC,CE',
            'numero_documento' => [
                'nullable', 'required_with:tipo_documento', 'string', 'max:11',
                Rule::unique('clientes', 'numero_documento')->ignore($cliente?->id),
                function (string $atributo, $valor, \Closure $fallar) {
                    $tipo = request('tipo_documento');
                    if ($tipo === 'DNI' && !preg_match('/^\d{8}$/', (string) $valor)) {
                        $fallar('El DNI debe tener 8 dígitos.');
                    } elseif ($tipo === 'RUC' && !preg_match('/^(10|15|16|17|20)\d{9}$/', (string) $valor)) {
                        $fallar('El RUC debe tener 11 dígitos y empezar con 10, 15, 16, 17 o 20.');
                    } elseif ($tipo === 'CE' && !preg_match('/^[A-Za-z0-9]{6,11}$/', (string) $valor)) {
                        $fallar('El carné de extranjería debe tener entre 6 y 11 caracteres.');
                    }
                },
            ],
            'dni_complementario' => ['nullable', 'regex:/^\d{8}$/'],
            'ruc_complementario' => ['nullable', 'regex:/^(10|15|16|17|20)\d{9}$/'],
            'nombre'       => 'required|string|max:255',
            'contacto'     => 'nullable|string|max:120',
            'direccion'    => 'nullable|string|max:255',
            'distrito'     => 'nullable|string|max:100',
            'provincia'    => 'nullable|string|max:100',
            'departamento' => 'nullable|string|max:100',
            'ubigeo'       => 'nullable|string|max:6',
            'telefono'     => 'nullable|string|max:20',
            'whatsapp'     => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s-]{6,30}$/'],
            'email'        => 'nullable|email|max:255',
            'notas'        => 'nullable|string|max:2000',
            'estado'       => 'required|in:activo,inactivo',
            'segmento'         => 'nullable|string|max:20',
            'listas_difusion'   => 'nullable|array',
            'listas_difusion.*' => ['nullable', Rule::in(array_keys(Cliente::LISTAS_DIFUSION))],
            'clasificacion'        => $this->reglaOpcion('clasificacion', $cliente),
            'como_ingreso'         => $this->reglaOpcion('como_ingreso', $cliente),
            'preferencia_contacto' => $this->reglaOpcion('preferencia_contacto', $cliente),
            'tipo_empresa'         => $this->reglaOpcion('tipo_empresa', $cliente),
            'especialidad'         => $this->reglaOpcion('especialidad', $cliente),
            'cargo'            => 'nullable|string|max:120',
            'empresa'          => 'nullable|string|max:190',
            'fecha_cumpleanos' => 'nullable|date|before:today',
            'edad'             => 'nullable|integer|min:0|max:120',
            'telefono_fijo'    => 'nullable|string|max:30',
            'anexo'            => 'nullable|string|max:15',
            'email_empresa'    => 'nullable|email|max:255',
            'redes_sociales'   => 'nullable|string|max:1000',
            'redes'            => 'nullable|array|max:12',
            'redes.*.red'      => ['nullable', Rule::in(array_keys(Cliente::REDES))],
            'redes.*.usuario'  => 'nullable|string|max:190',
            'comision'         => 'nullable|numeric|between:0,100',
            'preferencias'     => 'nullable|string|max:1000',
            'asesor'           => 'nullable|string|max:80',
            'origen'           => 'nullable|string|max:150',
        ];
    }

    private function mensajes(): array
    {
        return [
            'numero_documento.unique' => 'Este documento ya está registrado',
            'dni_complementario.regex' => 'El DNI debe tener 8 dígitos.',
            'ruc_complementario.regex' => 'El RUC debe tener 11 dígitos y empezar con 10, 15, 16, 17 o 20.',
            'nombre.required'         => 'El nombre es obligatorio',
            'numero_documento.required_with' => 'Ingrese el número de documento o deje vacío el tipo para registrarlo como prospecto',
            'tipo_documento.required_with'   => 'Elija el tipo de documento',
            'whatsapp.regex' => 'El WhatsApp solo puede llevar números, espacios, + y guiones.',
        ];
    }

    /** Deja las listas como arreglo sin vacíos ni repetidos (o null si no queda ninguna). */
    private function limpiarListas(array $validated): array
    {
        // El documento principal ya es el DNI o el RUC: no se guarda otra vez como complementario
        if (($validated['tipo_documento'] ?? null) === 'DNI') {
            $validated['dni_complementario'] = null;
        }
        if (($validated['tipo_documento'] ?? null) === 'RUC') {
            $validated['ruc_complementario'] = null;
        }

        // Redes sociales: solo las filas con usuario o enlace, sin repetir la misma red y usuario
        if (array_key_exists('redes', $validated)) {
            $validated['redes'] = collect((array) $validated['redes'])
                ->map(fn ($r) => ['red' => $r['red'] ?? 'otro', 'usuario' => trim((string) ($r['usuario'] ?? ''))])
                ->filter(fn ($r) => $r['usuario'] !== '')->unique(fn ($r) => $r['red'] . '|' . mb_strtolower($r['usuario']))->values()->all() ?: null;
        }

        // Si dejó la edad vacía y puso la fecha de nacimiento, la edad se calcula sola
        if (empty($validated['edad']) && !empty($validated['fecha_cumpleanos'])) {
            $validated['edad'] = \Illuminate\Support\Carbon::parse($validated['fecha_cumpleanos'])->age;
        }

        if (array_key_exists('listas_difusion', $validated)) {
            $validated['listas_difusion'] = array_values(array_unique(array_filter((array) $validated['listas_difusion']))) ?: null;
        }

        return $validated;
    }

    /** Campos del cliente que el formulario de alta puede autocompletar desde un duplicado. */
    private const CAMPOS_AUTOCOMPLETAR = [
        'tipo_documento', 'numero_documento', 'dni_complementario', 'ruc_complementario', 'nombre', 'direccion', 'departamento',
        'provincia', 'distrito', 'ubigeo', 'contacto', 'telefono', 'email', 'estado', 'notas', 'segmento', 'especialidad', 'cargo',
        'empresa', 'fecha_cumpleanos', 'edad', 'whatsapp', 'redes', 'telefono_fijo', 'anexo', 'email_empresa', 'redes_sociales', 'comision', 'preferencias',
        'asesor', 'origen', 'clasificacion', 'como_ingreso', 'preferencia_contacto', 'tipo_empresa',
    ];

    /**
     * Clientes que ya existen con el mismo nombre, DNI o RUC que se está por registrar.
     * Devuelve también sus datos para que el formulario pueda autocompletarse con ellos.
     */
    public function duplicados(Request $request)
    {
        $nombre = preg_replace('/\s+/u', ' ', trim((string) $request->query('nombre')));
        $documento = preg_replace('/\D+/', '', (string) $request->query('documento'));
        $ignorar = (int) $request->query('ignorar');

        if (mb_strlen($nombre) < 3 && strlen($documento) < 8) {
            return response()->json(['coincidencias' => []]);
        }

        $consulta = Cliente::query()->when($ignorar, fn ($q) => $q->whereKeyNot($ignorar))->where(function ($q) use ($nombre, $documento) {
            if (mb_strlen($nombre) >= 3) {
                $q->orWhereRaw("TRIM(REGEXP_REPLACE(nombre, '[[:space:]]+', ' ')) = ?", [$nombre]);
            }
            if (strlen($documento) >= 8) {
                $q->orWhere('numero_documento', $documento)->orWhere('dni_complementario', $documento)->orWhere('ruc_complementario', $documento);
            }
        });

        $coincidencias = $consulta->limit(5)->get()->map(function (Cliente $c) use ($nombre, $documento) {
            $motivos = [];
            if ($nombre !== '' && mb_strtolower(preg_replace('/\s+/u', ' ', trim($c->nombre))) === mb_strtolower($nombre)) {
                $motivos[] = 'nombre';
            }
            if ($documento !== '') {
                if ($c->dni === $documento || ($c->tipo_documento === 'DNI' && $c->numero_documento === $documento)) {
                    $motivos[] = 'DNI';
                }
                if ($c->ruc === $documento || ($c->tipo_documento === 'RUC' && $c->numero_documento === $documento)) {
                    $motivos[] = 'RUC';
                }
                if (!array_intersect(['DNI', 'RUC'], $motivos) && $c->numero_documento === $documento) {
                    $motivos[] = 'documento';
                }
            }

            return [
                'id'      => $c->id,
                'codigo'  => $c->codigo,
                'nombre'  => $c->nombre,
                'motivos' => $motivos,
                'url'     => route('clientes.show', $c, false),
                'datos'   => collect(self::CAMPOS_AUTOCOMPLETAR)->mapWithKeys(fn ($campo) => [$campo => $c->{$campo} instanceof \DateTimeInterface ? $c->{$campo}->format('Y-m-d') : $c->{$campo}])->all(),
            ];
        })->values();

        return response()->json(['coincidencias' => $coincidencias]);
    }

    public function store(Request $request)
    {
        $validated = $this->limpiarListas($request->validate($this->reglas(), $this->mensajes()));

        $cliente = Cliente::create($validated);

        if ($request->wantsJson()) {
            return response()->json([
                'id'     => $cliente->id,
                'nombre' => $cliente->nombre,
            ]);
        }

        return redirect()
            ->route('clientes.show', $cliente)
            ->with('success', 'Cliente registrado exitosamente');
    }

    public function show(Cliente $cliente)
    {
        $ventas = $cliente->ventas()->with('serieComprobante')->latest('fecha')->latest('id')->limit(15)->get();
        $cotizaciones = $cliente->cotizaciones()->latest('fecha')->latest('id')->limit(15)->get();

        $comprasValidas = $cliente->ventas()->whereNotIn('estado_pago', ['anulado', 'cancelado', 'cotizacion'])
            ->whereNotIn('tipo_comprobante', Cliente::TIPOS_NOTA);
        $resumen = [
            'ventas'          => (clone $comprasValidas)->count(),
            'total_comprado'  => (float) (clone $comprasValidas)->sum('total'),
            'ultima_compra'   => (clone $comprasValidas)->max('fecha'),
            'cotizaciones_vigentes' => $cliente->cotizaciones()->vigentes()->count(),
            'monto_cotizado'  => (float) $cliente->cotizaciones()->vigentes()->sum('total'),
        ];
        $resumen['ticket_promedio'] = $resumen['ventas'] > 0 ? $resumen['total_comprado'] / $resumen['ventas'] : 0.0;

        $seguimientos = $cliente->seguimientos()->get();
        $proyectos = $cliente->proyectos()->get();

        $canEdit = $this->rol() === 'Administración';
        $canDelete = in_array($this->rol(), ['Administración', 'Contador'], true);
        $soloSolicita = $this->rol() !== 'Administración';

        return view('clientes.show', compact('cliente', 'ventas', 'cotizaciones', 'resumen', 'seguimientos', 'proyectos', 'canEdit', 'canDelete', 'soloSolicita'));
    }

    public function edit(Cliente $cliente)
    {
        return view('clientes.edit', compact('cliente'));
    }

    public function update(Request $request, Cliente $cliente)
    {
        $validated = $this->limpiarListas($request->validate($this->reglas($cliente), $this->mensajes()));

        $cliente->update($validated);

        if ($request->wantsJson()) {
            return response()->json([
                'id'     => $cliente->id,
                'nombre' => $cliente->nombre,
            ]);
        }

        return redirect()
            ->route('clientes.show', $cliente)
            ->with('success', 'Cliente actualizado exitosamente');
    }

    /** Solo se elimina un cliente sin historial; con ventas o cotizaciones se recomienda inactivarlo. */
    public function destroy(Cliente $cliente)
    {
        if ($cliente->ventas()->withTrashed()->exists() || $cliente->cotizaciones()->exists()) {
            return redirect()
                ->route('clientes.show', $cliente)
                ->with('error', 'No se puede eliminar: tiene ventas o cotizaciones. Puede marcarlo como inactivo desde «Editar».');
        }

        $cliente->delete();

        return redirect()->route('clientes.index')->with('success', 'Cliente eliminado exitosamente');
    }

    /** Descarga la lista filtrada en CSV (abre directo en Excel). */
    /** Exporta la lista actual: Excel con la estructura de la base comercial (por defecto) o el CSV plano con ?formato=csv. */
    public function exportar(Request $request): StreamedResponse
    {
        if ($request->input('formato') !== 'csv') {
            $clientes = $this->consulta($request)->conTotalComprado()
                ->withCount(['ventas' => fn ($q) => $q->whereNotIn('tipo_comprobante', Cliente::TIPOS_NOTA)])
                ->with(['seguimientos', 'proyectos'])
                ->orderByRaw('codigo IS NULL')->orderByRaw('CAST(SUBSTRING(codigo, 4) AS UNSIGNED)')->orderBy('nombre')
                ->get();
            $libro = \App\Support\ExportadorClientes::libro($clientes);

            return response()->streamDownload(function () use ($libro) {
                (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->save('php://output');
            }, 'clientes-' . ($this->base($request) === 'comercial' ? 'base-comercial-' : 'base-completa-') . now()->format('Y-m-d') . '.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        $clientes = $this->consulta($request)->conTotalComprado()->withCount(['ventas' => fn ($q) => $q->whereNotIn('tipo_comprobante', Cliente::TIPOS_NOTA)])->orderBy('nombre');

        return response()->streamDownload(function () use ($clientes) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM: Excel respeta las tildes
            fputcsv($out, ['ID cliente', 'DNI', 'RUC', 'Tipo doc.', 'Documento', 'Nombre / Razón social', 'Segmento', 'Clasificación', 'Cómo ingresó', 'Preferencia de contacto', 'Especialidad', 'Tipo de empresa', 'Listas de difusión', 'Contacto', 'Cargo', 'Empresa', 'Teléfono', 'Teléfono fijo', 'Correo', 'Correo empresa', 'Dirección', 'Distrito', 'Provincia', 'Departamento', 'Cumpleaños', 'Asesor', 'Estado', 'Verificación', 'Ventas', 'Total comprado (S/)', 'Notas'], ';');
            $clientes->chunk(500, function ($lote) use ($out) {
                foreach ($lote as $c) {
                    fputcsv($out, [
                        $c->codigo, $c->dni, $c->ruc, $c->tipo_documento ?? 'SIN DOC.', $c->numero_documento, $c->nombre, $c->segmento, $c->clasificacion, $c->como_ingreso, $c->preferencia_contacto, $c->especialidad, $c->tipo_empresa, implode(', ', $c->etiquetas_difusion), $c->contacto, $c->cargo, $c->empresa,
                        $c->telefono, $c->telefono_fijo, $c->email, $c->email_empresa,
                        $c->direccion, $c->distrito, $c->provincia, $c->departamento, $c->fecha_cumpleanos?->format('d/m'), $c->asesor, $c->estado, $c->verificacion,
                        $c->ventas_count, number_format((float) $c->total_comprado, 2, '.', ''), $c->notas,
                    ], ';');
                }
            });
            fclose($out);
        }, 'clientes-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Contactos de las listas elegidas que pueden entrar a una lista de difusión de WhatsApp:
     * con celular válido (9 dígitos que empieza con 9) y sin número repetido.
     */
    private function contactosDifusion(Request $request): array
    {
        $listas = $this->listasPedidas($request);
        $clientes = $listas
            ? Cliente::query()->enListas($listas)
                ->when($request->filled('estado'), fn ($q) => $q->where('estado', $request->estado))
                ->orderBy('nombre')->get(['id', 'nombre', 'telefono', 'listas_difusion'])
            : collect();

        $incluidos = [];
        $sinCelular = 0;
        $repetidos = 0;
        foreach ($clientes as $c) {
            $celular = $c->celularWhatsapp();
            if ($celular === null) {
                $sinCelular++;
            } elseif (isset($incluidos[$celular])) {
                $repetidos++;
            } else {
                $incluidos[$celular] = ['nombre' => $c->nombre, 'celular' => '+51' . $celular, 'listas' => implode(', ', $c->etiquetas_difusion)];
            }
        }

        return ['listas' => $listas, 'incluidos' => array_values($incluidos), 'sin_celular' => $sinCelular, 'repetidos' => $repetidos];
    }

    /** Cuántos contactos entrarían y cuántos se omiten, para mostrarlo antes de descargar. */
    public function resumenDifusion(Request $request)
    {
        $r = $this->contactosDifusion($request);

        return response()->json([
            'listas'      => $r['listas'],
            'incluidos'   => count($r['incluidos']),
            'sin_celular' => $r['sin_celular'],
            'repetidos'   => $r['repetidos'],
        ]);
    }

    /** CSV para cargar en WhatsApp: nombre, celular en formato +51 y listas; omite a quien no tiene celular válido. */
    public function exportarDifusion(Request $request)
    {
        $r = $this->contactosDifusion($request);
        if (!$r['listas']) {
            return redirect()->route('clientes.index')->with('error', 'Elija al menos una lista de difusión para exportar.');
        }

        return response()->streamDownload(function () use ($r) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Nombre', 'Celular', 'Listas'], ';');
            foreach ($r['incluidos'] as $fila) {
                fputcsv($out, [$fila['nombre'], $fila['celular'], $fila['listas']], ';');
            }
            fclose($out);
        }, 'difusion-' . implode('-', $r['listas']) . '-' . now()->format('Y-m-d') . '.csv', [
            'Content-Type'            => 'text/csv; charset=UTF-8',
            'X-Contactos-Incluidos'   => count($r['incluidos']),
            'X-Contactos-Sin-Celular' => $r['sin_celular'],
        ]);
    }

    public function consultarDocumento(Request $request)
    {
        $tipoEntrada   = $request->input('tipo', 'DNI');
        $numeroEntrada = $request->input('numero', '');
        $tipo   = is_string($tipoEntrada) ? strtoupper($tipoEntrada) : 'DNI';
        $numero = is_string($numeroEntrada) ? trim($numeroEntrada) : '';
        $sunat  = app(SunatService::class);

        if ($tipo === 'RUC') {
            $result = $sunat->consultarRuc($numero);
            if (!$result['success']) {
                return response()->json(['error' => $result['message']], 422);
            }
            return response()->json([
                'nombre'       => $result['data']['razon_social']     ?? '',
                'razon_social' => $result['data']['razon_social']     ?? '',
                'direccion'    => $result['data']['direccion_fiscal']  ?? '',
                'distrito'     => $result['data']['distrito']          ?? '',
                'provincia'    => $result['data']['provincia']         ?? '',
                'departamento' => $result['data']['departamento']      ?? '',
                'ubigeo'       => $result['data']['ubigeo']             ?? '',
            ]);
        }

        $result = $sunat->consultarDni($numero);
        if (!$result['success']) {
            return response()->json(['error' => $result['message']], 422);
        }
        return response()->json([
            'nombre' => $result['data']['nombre'] ?? '',
        ]);
    }
}

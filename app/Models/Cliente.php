<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cliente extends Model
{
    use HasFactory;

    protected $fillable = [
        'en_base_comercial',
        'tipo_documento',
        'numero_documento',
        'dni_complementario',
        'ruc_complementario',
        'nombre',
        'contacto',
        'direccion',
        'distrito',
        'provincia',
        'departamento',
        'ubigeo',
        'telefono',
        'email',
        'notas',
        'estado',
        'segmento',
        'clasificacion',
        'como_ingreso',
        'preferencia_contacto',
        'tipo_empresa',
        'listas_difusion',
        'especialidad',
        'cargo',
        'empresa',
        'fecha_cumpleanos',
        'telefono_fijo',
        'anexo',
        'email_empresa',
        'redes_sociales',
        'whatsapp',
        'edad',
        'redes',
        'comision',
        'preferencias',
        'asesor',
        'ultima_atencion_por',
        'ultima_atencion_en',
        'origen',
        'verificacion',
        'verificado_at',
    ];

    protected $casts = [
        'en_base_comercial' => 'boolean',
        'fecha_cumpleanos' => 'date',
        'ultima_atencion_en' => 'date',
        'listas_difusion'  => 'array',
        'redes'            => 'array',
        'edad'             => 'integer',
        'verificado_at'    => 'datetime',
        'comision'         => 'decimal:2',
    ];

    public function setContactoAttribute($valor): void
    {
        $this->attributes['contacto'] = \App\Support\NombrePropio::formatear(is_string($valor) ? $valor : null);
    }

    /** Segmentos de la base comercial. */
    public const SEGMENTOS = [
        'ARQ' => 'Arquitecto', 'ING' => 'Ingeniero', 'DIS' => 'Diseñador', 'DEC' => 'Decorador',
        'PN' => 'Persona natural', 'PJ' => 'Persona jurídica', 'CF' => 'Cliente final', 'NEG' => 'Negocio',
    ];

    /** Listas de difusión de WhatsApp (un cliente puede estar en varias). */
    public const LISTAS_DIFUSION = [
        'arquitecto'    => 'Arquitecto/a',
        'ingeniero'     => 'Ingeniero/a',
        'disenador'     => 'Diseñador/a',
        'decorador'     => 'Decorador/a',
        'cliente_final' => 'Clientes finales',
        'paisajista'    => 'Paisajista',
        'mama'          => 'Mamá',
        'papa'          => 'Papá',
        'mujer'         => 'Mujer',
        'hombre'        => 'Hombre',
    ];

    /** Redes sociales que se pueden registrar (varias por cliente): etiqueta, ícono de Font Awesome, color y base del enlace. */
    public const REDES = [
        'instagram' => ['etiqueta' => 'Instagram', 'icono' => 'fab fa-instagram', 'color' => '#E1306C', 'url' => 'https://instagram.com/'],
        'facebook'  => ['etiqueta' => 'Facebook', 'icono' => 'fab fa-facebook', 'color' => '#1877F2', 'url' => 'https://facebook.com/'],
        'tiktok'    => ['etiqueta' => 'TikTok', 'icono' => 'fab fa-tiktok', 'color' => '#111827', 'url' => 'https://tiktok.com/@'],
        'linkedin'  => ['etiqueta' => 'LinkedIn', 'icono' => 'fab fa-linkedin', 'color' => '#0A66C2', 'url' => 'https://linkedin.com/in/'],
        'x'         => ['etiqueta' => 'X (Twitter)', 'icono' => 'fab fa-x-twitter', 'color' => '#111827', 'url' => 'https://x.com/'],
        'youtube'   => ['etiqueta' => 'YouTube', 'icono' => 'fab fa-youtube', 'color' => '#FF0000', 'url' => 'https://youtube.com/@'],
        'pinterest' => ['etiqueta' => 'Pinterest', 'icono' => 'fab fa-pinterest', 'color' => '#E60023', 'url' => 'https://pinterest.com/'],
        'behance'   => ['etiqueta' => 'Behance', 'icono' => 'fab fa-behance', 'color' => '#1769FF', 'url' => 'https://behance.net/'],
        'web'       => ['etiqueta' => 'Página web', 'icono' => 'fas fa-globe', 'color' => '#0D9488', 'url' => 'https://'],
        'otro'      => ['etiqueta' => 'Otra red', 'icono' => 'fas fa-share-nodes', 'color' => '#6B7280', 'url' => null],
    ];

    /** Las redes del cliente con su ícono, color y enlace (si se puede armar). */
    public function getRedesListaAttribute(): array
    {
        return collect((array) $this->redes)->map(function ($r) {
            $def = self::REDES[$r['red'] ?? ''] ?? self::REDES['otro'];
            $usuario = trim((string) ($r['usuario'] ?? ''));
            $enlace = preg_match('#^https?://#i', $usuario)
                ? $usuario
                : ($def['url'] && $usuario !== '' ? $def['url'] . ltrim($usuario, '@/') : null);

            return ['red' => $r['red'] ?? 'otro', 'usuario' => $usuario, 'etiqueta' => $def['etiqueta'], 'icono' => $def['icono'], 'color' => $def['color'], 'enlace' => $enlace];
        })->filter(fn ($r) => $r['usuario'] !== '')->values()->all();
    }

    /** Enlace de «wa.me» con el WhatsApp del cliente (un número de 9 dígitos se toma como peruano). */
    public function getWhatsappEnlaceAttribute(): ?string
    {
        $digitos = preg_replace('/\D+/', '', (string) $this->whatsapp);
        if ($digitos === '') {
            return null;
        }

        return 'https://wa.me/' . (strlen($digitos) === 9 ? '51' . $digitos : $digitos);
    }

    /** Notas de crédito/débito: ajustan una venta, no cuentan como compra. */
    public const TIPOS_NOTA = ['nc_factura', 'nc_boleta', 'nota_credito', 'nota_debito'];

    /** Al crear, asigna el siguiente ID correlativo: KYR001, KYR002… */
    protected static function booted(): void
    {
        // Nombres ordinarios con solo la inicial en mayúscula; las razones sociales no se tocan
        static::saving(function (Cliente $c) {
            if (is_string($c->attributes['nombre'] ?? null)) {
                $c->attributes['nombre'] = \App\Support\NombrePropio::nombreCliente($c->attributes['nombre'], $c->attributes['numero_documento'] ?? null);
            }
        });

        static::creating(function (Cliente $cliente) {
            // Solo la base comercial lleva ID correlativo; la lista de difusión no
            if (blank($cliente->codigo) && $cliente->en_base_comercial !== false) {
                $ultimo = (int) static::query()->max(\Illuminate\Support\Facades\DB::raw('CAST(SUBSTRING(codigo, 4) AS UNSIGNED)'));
                $cliente->codigo = 'KYR' . str_pad((string) ($ultimo + 1), 3, '0', STR_PAD_LEFT);
            }
        });
    }

    /** DNI del cliente: el documento principal si es DNI, o el que se registró aparte (titular o representante). */
    public function getDniAttribute(): ?string
    {
        return $this->tipo_documento === 'DNI' ? $this->numero_documento : ($this->dni_complementario ?: null);
    }

    /** RUC del cliente: el documento principal si es RUC, o el del negocio de una persona natural. */
    public function getRucAttribute(): ?string
    {
        return $this->tipo_documento === 'RUC' ? $this->numero_documento : ($this->ruc_complementario ?: null);
    }

    public function ventas()
    {
        return $this->hasMany(Venta::class);
    }

    public function cotizaciones()
    {
        return $this->hasMany(Cotizacion::class);
    }

    public function seguimientos()
    {
        return $this->hasMany(ClienteSeguimiento::class)->orderByDesc('fecha')->orderByDesc('id');
    }

    public function proyectos()
    {
        return $this->hasMany(ClienteProyecto::class)->orderByDesc('fecha_recepcion')->orderByDesc('id');
    }

    public function cuentasPorCobrar()
    {
        return $this->hasMany(CuentaPorCobrar::class);
    }

    public function scopeActivos($query)
    {
        return $query->where('estado', 'activo');
    }

    /** Busca por nombre, documento, teléfono, correo o contacto. */
    public function scopeBuscar($query, ?string $termino)
    {
        // Varias palabras («perez sac») exigen todas; los comodines de LIKE que escriba el usuario se buscan tal cual
        return \App\Support\Buscador::aplicar($query, $termino, ['nombre', 'email', 'contacto', 'empresa'], ['numero_documento', 'codigo', 'dni_complementario', 'ruc_complementario', 'telefono']);
    }

    /** Clientes que están en alguna de las listas indicadas (claves de LISTAS_DIFUSION). */
    public function scopeEnListas($query, array $claves)
    {
        $claves = array_values(array_intersect($claves, array_keys(self::LISTAS_DIFUSION)));
        if (!$claves) {
            return $query;
        }

        return $query->where(function ($q) use ($claves) {
            foreach ($claves as $clave) {
                // JSON_CONTAINS existe en MariaDB 10.2+ y MySQL 5.7+; el valor se compara como texto JSON
                $q->orWhereRaw('JSON_CONTAINS(listas_difusion, ?)', [json_encode($clave)]);
            }
        });
    }

    /** Etiquetas legibles de las listas del cliente, en el orden de LISTAS_DIFUSION. */
    public function getEtiquetasDifusionAttribute(): array
    {
        $propias = (array) $this->listas_difusion;

        return array_values(array_filter(
            self::LISTAS_DIFUSION,
            fn ($etiqueta, $clave) => in_array($clave, $propias, true),
            ARRAY_FILTER_USE_BOTH
        ));
    }

    /** Celular peruano de 9 dígitos que empieza con 9, o null si no hay uno válido (acepta +51 y separadores). */
    public function celularWhatsapp(): ?string
    {
        foreach (preg_split('/[\/,;|]+/', (string) $this->telefono) as $trozo) {
            $digitos = preg_replace('/\D+/', '', $trozo);
            if (strlen($digitos) === 11 && str_starts_with($digitos, '519')) {
                $digitos = substr($digitos, 2);
            }
            if (preg_match('/^9\d{8}$/', $digitos)) {
                return $digitos;
            }
        }

        return null;
    }

    /** Contacto todavía sin documento: no se le puede emitir comprobante hasta completarlo. */
    public function getEsProspectoAttribute(): bool
    {
        return $this->numero_documento === null || $this->numero_documento === '';
    }

    /** Base comercial: solo los clientes con ID correlativo (KYR001…). Quien no tiene ID está únicamente en la base completa. */
    public function scopeBaseComercial($query)
    {
        return $query->whereNotNull('codigo');
    }

    /** Cliente con datos por completar: sin DNI/RUC, o sin teléfono ni correo. */
    public function scopeConDatosPorCompletar($query)
    {
        return $query->where(fn ($q) => $q->whereNull('numero_documento')->orWhere('numero_documento', '')
            ->orWhere(fn ($s) => $s->where(fn ($t) => $t->whereNull('telefono')->orWhere('telefono', ''))->where(fn ($e) => $e->whereNull('email')->orWhere('email', ''))));
    }

    public function scopeProspectos($query)
    {
        return $query->whereNull('numero_documento');
    }

    /** Cliente con RUC (empresa o persona con negocio): puede recibir factura. */
    public function getEsEmpresaAttribute(): bool
    {
        return $this->tipo_documento === 'RUC';
    }

    /** Ventas que cuentan como compra (sin anuladas, canceladas ni cotizaciones antiguas). */
    public function scopeConTotalComprado($query)
    {
        return $query->withSum(
            ['ventas as total_comprado' => fn ($v) => $v->whereNotIn('estado_pago', ['anulado', 'cancelado', 'cotizacion'])
                ->whereNotIn('tipo_comprobante', self::TIPOS_NOTA)],
            'total'
        );
    }
}

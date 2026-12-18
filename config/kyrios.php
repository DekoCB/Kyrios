<?php

/**
 * Listas de filtros del catálogo Kyrios (hojas "Estilo", "Tipo de instalación" y "Tipo de proyecto" del Excel).
 * En la base se guarda el identificador (slug, sin tildes); aquí está el nombre que se muestra.
 * 'alias' = cabeceras del Excel (minúsculas, sin tildes) que corresponden a otro identificador.
 */
return [
    'estilos' => [
        'clasico' => 'Clásico', 'clasico-moderno' => 'Clásico-moderno', 'moderno' => 'Moderno',
        'contemporaneo' => 'Contemporáneo', 'minimalista' => 'Minimalista', 'rustico' => 'Rústico',
        'nautico' => 'Náutico', 'vintage' => 'Vintage', 'industrial' => 'Industrial', 'tech' => 'Tech',
        'nordico' => 'Nórdico', 'ingles' => 'Inglés',
    ],

    'tipos_instalacion' => [
        'colgante' => 'Colgante', 'colgante-doble-altura' => 'Colgante doble altura', 'plafon' => 'Plafón',
        'aplique' => 'Aplique', 'sobre-mesa' => 'Sobre mesa', 'pie' => 'Pie', 'escritorio' => 'Escritorio',
        'lectura' => 'Lectura', 'empotrado-de-techo' => 'Empotrado de techo', 'empotrado-de-piso' => 'Empotrado de piso',
        'empotrado-sobre-muro' => 'Empotrado sobre muro', 'ventilador' => 'Ventilador', 'estacas' => 'Estacas',
        'balizas' => 'Balizas', 'empotrado-sumergible' => 'Empotrado sumergible',
        'luminarias-portatiles' => 'Luminarias portátiles', 'proyectores' => 'Proyectores',
        'sistema-de-riel' => 'Sistema de riel', 'tiras-led' => 'Tiras LED', 'postes' => 'Postes', 'luz-guia' => 'Luz guía',
    ],

    'tipos_proyecto' => [
        'residencial' => 'Residencial', 'comercial' => 'Comercial', 'oficina' => 'Oficina', 'hotelero' => 'Hotelero',
        'restaurante' => 'Restaurante', 'laboratorio' => 'Laboratorio', 'centro-medico' => 'Centro médico',
        'estacion-de-servicios' => 'Estación de servicios', 'paisajismo' => 'Paisajismo', 'clubes' => 'Clubes',
        'condominios' => 'Condominios', 'urbano' => 'Urbano', 'galerias-y-museos' => 'Galerías y museos',
    ],

    /** Valores iniciales de las listas desplegables del producto (Excel «Productos RECUPERADO»). Se gestionan en Catálogo > Listas de productos. */
    'listas' => [
        'linea' => ['titulo' => 'Línea', 'largo' => 60, 'valores' => ['GROK (G)', 'DECORATIVE (D)', 'OUTDOOR (O)', 'ALABASTER (A)', 'LA CREU (LC)', 'TECHNICAL (T)', 'ARCHITECTURAL (AR)', 'INDOOR (I)', 'FAN (F)', 'PRO (P)', 'CENTERPIECES (CP)', 'CONTEMPORARY (CL)']],
        'procedencia' => ['titulo' => 'Procedencia', 'largo' => 40, 'valores' => ['ESPAÑA', 'CHINA', 'BRASIL', 'USA', 'LETONIA', 'AUSTRIA']],
        'uso' => ['titulo' => 'Uso', 'largo' => 40, 'valores' => ['Interior', 'Exterior', 'alumbrado público', 'piscina', 'espejo agua', 'jardines']],
        'aplicacion' => ['titulo' => 'Aplicación 2', 'largo' => 60, 'valores' => ['de pie', 'de mesa', 'de escritorio', 'de lectura', 'braquete', 'colgante', 'plafón', 'proyector', 'riel', 'empotrado de techo', 'empotrado de techo recesado', 'adosado', 'bañador', 'estaca', 'hermético', 'sumergible', 'empotrado de pared', 'empotrado de piso', 'baliza', 'reflector']],
        'tamano' => ['titulo' => 'Tamaño', 'largo' => 20, 'valores' => ['grande', 'mediano(a)', 'chico(a)']],
        'acabado' => ['titulo' => 'Color / Acabado', 'largo' => 60, 'valores' => ['blanco(a)', 'negro(a)', 'gris urbano', 'gris', 'beige', 'cromo', 'oro satinado', 'niquel satinado', 'cobre', 'transparente', 'transparente prismático', 'niquel', 'aluminio', 'acero', 'bronce', 'marron', 'rojo', 'opal', 'madera teca', 'fume', 'gris concreto', 'pan de plata', 'patiné', 'pino', 'imbuia', 'teca', 'louro freijo', 'blanco iridiscente', 'palo rosa', 'oro', 'plata', 'verde esmeralda', 'verde azulado', 'verde petroleo', 'verde oliva', 'cappuccino', 'negro brillante', 'marsala', 'coral', 'azul petroleo', 'azul acero', 'betula', 'vino', 'ambar', 'anaranjado', 'rosa', 'celeste', 'amarillo']],
        'material' => ['titulo' => 'Material', 'largo' => 60, 'valores' => ['PMMA', 'polipropileno', 'acero inox', 'acero inox. 202', 'acero inox. 304', 'acero inox 316', 'acero inox 294', 'aluminio', 'aluminio de alta pureza', 'tecnopolimero', 'zamak', 'cristal', 'acrilico', 'policarbonato', 'madera', 'metal', 'vintage', 'tela', 'acero', 'ABS', 'poliuretano', 'espejo', 'cuero', 'concreto', 'polietileno', 'latón', 'yeso', 'silicona']],
        'fuente_luz' => ['titulo' => 'Fuente de luz', 'largo' => 40, 'valores' => ['LED integrado', 'LED', 'halógena', 'ahorrador(a)', 'incandescente', 'fluorescente', 'H.M.', 'V.S.']],
        'socket' => ['titulo' => 'Socket', 'largo' => 30, 'valores' => ['E27', 'GU10', 'GU5.3', 'G9', 'G53', '2G11', 'GX53', 'E27/PAR20', 'E27/PAR30', 'E27/PAR25', 'E27/PAR38', 'T5/Circular', 'T5/Recto', 'T8/Circular', 'T8/Recto', 'R7S', 'G24D1', 'G24D2', 'G24D3', 'G12', 'G12 8.5', 'GY6.35', 'GX24Q2', 'GX24Q3', 'GX24Q4', 'E14', 'GU4', 'G13', 'G24q1', 'G24q2', 'G24q3', 'G8.5', '2Gx13', 'GX24d3']],
        'num_lamparas' => ['titulo' => 'Número de lámparas', 'largo' => 10, 'valores' => ['x1', 'x2', 'x3', 'x4', 'x5', 'x6', 'x7', 'x8', 'x9', 'x10', 'x11', 'x12', 'x13', 'x14', 'x15', 'x16', 'x17', 'x18', 'x19', 'x20']],
        'nivel_potencia' => ['titulo' => 'Nivel de potencia', 'largo' => 40, 'valores' => ['alta potencia', 'mediana potencia', 'baja potencia']],
        'tonalidad' => ['titulo' => 'Tonalidad de luz', 'largo' => 40, 'valores' => ['luz cálida', 'luz neutral', 'luz fría', 'RGB', 'luz cálida / RGB', 'luz neutral / RGB', 'luz fría / RGB']],
        'temperatura_color' => ['titulo' => 'T° de color (K)', 'largo' => 6, 'valores' => ['2300', '2400', '2700', '2900', '3000', '3200', '3500', '3700', '4000', '4100', '5000', '5400', '5700', '6000']],
        'voltaje' => ['titulo' => 'Voltaje', 'largo' => 40, 'valores' => ['F.T. no indica', '12 vdc', '12 vac', '24 vdc', '350 mA', '500 mA', '700 mA']],
        'driver' => ['titulo' => 'Driver', 'largo' => 30, 'valores' => ['incluido', 'no incluido']],
        'protocolo' => ['titulo' => 'Protocolo de regulación', 'largo' => 80, 'valores' => ['on/off', 'Especificación en lámpara', '1-10V', 'Corte de fase', 'DALI', 'DMX', 'Regulación de intensidad táctil']],
        'ip' => ['titulo' => 'IP', 'largo' => 10, 'valores' => ['20', '23', '34', '40', '43', '44', '50', '53', '54', '64', '65', '66', '67', '68']],
        'ik' => ['titulo' => 'IK', 'largo' => 10, 'valores' => ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10']],
        'ficha_tecnica' => ['titulo' => 'Ficha técnica', 'largo' => 80, 'valores' => ['SI', 'NO', 'Pagina de catalogo']],
    ],

    /** Ambientes que se pueden marcar en cada producto por sector (columnas de la hoja «Base de Productos» del Excel). */
    'ambientes' => [
        'residencial' => ['Fachada', 'Ingreso / hall', 'Baño de visita', 'Escritorio', 'Sala', 'Comedor', 'Terraza', 'Jardín', 'Cocina', 'Dormitorio', 'SSHH', 'Sala de TV', 'Walk-in closet', 'Área de servicio'],
        'comercial' => ['Fachada', 'Vitrina', 'Counter', 'Showroom', 'Mueble vitrina', 'Exhibidor', 'Mesa de atención', 'Oficina', 'SSHH', 'Probadores', 'Estacionamiento'],
        'oficina' => ['Fachada', 'Recepción', 'Counter', 'Oficinas abiertas', 'Oficinas cerradas', 'Sala de reuniones', 'Directorio', 'Kitchenette', 'Terraza', 'SSHH', 'Archivador'],
        'hotelero' => ['Fachada', 'Recepción', 'Counter', 'Lobby', 'Business center', 'Sala de reuniones', 'SUM', 'Corredores', 'Restaurante', 'Bar', 'Habitación', 'SSHH', 'Área de servicio', 'Estacionamiento', 'Terraza', 'Gimnasio', 'SPA'],
        'restaurante' => ['Fachada', 'Recepción', 'Counter', 'Salón', 'Buffet', 'SSHH', 'Cocina', 'Estacionamiento', 'Área de servicio', 'Oficina', 'Depósito'],
        'laboratorio' => ['Fachada', 'Recepción', 'Counter', 'Oficinas abiertas', 'Oficinas cerradas', 'Sala de reuniones', 'Directorio', 'Comedor', 'SSHH', 'Laboratorio', 'Depósito', 'Corredores', 'Estacionamiento'],
        'centro-medico' => ['Fachada', 'Recepción', 'Counter', 'Consultorio', 'Quirófano', 'Sala de reuniones', 'Sala de espera', 'SSHH', 'Restaurante', 'Depósito', 'Estacionamiento', 'Corredores'],
        'estacion-de-servicios' => ['Fachada', 'Tienda', 'Zona de mesas', 'SSHH', 'Islas de atención'],
        'paisajismo' => ['Perímetros', 'Jardinera', 'Macizos', 'Árboles y plantas altas', 'Cercos vivos / jardín vertical', 'Espejo de agua / piletas', 'Pérgola', 'Caminos', 'Jardines'],
        'clubes' => ['Fachada', 'Recepción', 'Oficina', 'Restaurante', 'Caminos', 'Zona de juegos', 'Canchas deportivas', 'Salones sociales', 'Estacionamiento', 'Área de servicio'],
        'condominios' => ['Fachada', 'Ingresos privados', 'Caminos', 'Pista interna', 'Club house', 'Cines', 'Gimnasio', 'Piscina'],
        'urbano' => ['Ornamental', 'Alamedas', 'Parques', 'Veredas', 'Pérgolas'],
        'galerias-y-museos' => ['Fachada', 'Recepción', 'Corredores', 'Counter', 'Salones'],
    ],

    /*
     * Cotizaciones: valores por defecto del formulario (se pueden cambiar en cada cotización).
     */
    // Proformas: el número oficial es IL-{correlativo de 5 dígitos}/{año}; «inicio» es el primer correlativo a usar
    'proforma' => [
        'inicio' => (int) env('PROFORMA_INICIO', 1),
    ],

    // Recursos humanos: control de asistencia
    'rrhh' => [
        'tolerancia_min'   => (int) env('RRHH_TOLERANCIA_MIN', 10),
        // Marcar asistencia desde el sistema exige selfie y ubicación (apagar solo en pruebas o si un puesto no tiene cámara)
        'exigir_foto_ubicacion' => (bool) env('RRHH_EXIGIR_FOTO_UBICACION', true),
        'dias_laborables'  => [1, 2, 3, 4, 5], // 1 = lunes … 7 = domingo
    ],

    'cotizacion' => [
        'validez_dias' => 7,
        'condiciones'  => \App\Support\CondicionesCotizacion::porDefecto('PEN'),
    ],

    // Usuario de Administración inicial (php artisan db:seed). Se lee aquí para que funcione con config:cache.
    // Fuera de local/testing el seeder exige ADMIN_EMAIL y ADMIN_PASSWORD.
    'admin' => [
        'nombre'   => env('ADMIN_NAME', 'Administración'),
        'email'    => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'alias' => [
        'estilos' => ['contenporaneo' => 'contemporaneo'],
        'tipos_instalacion' => ['empotrados sumergibles' => 'empotrado-sumergible'],
    ],
];

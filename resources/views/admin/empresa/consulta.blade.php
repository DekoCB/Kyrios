<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Empresa - {{ config('app.name') }}</title>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    @include('partials.tema-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50">
<x-sidebar :role="auth()->user()->role->nombre" />
<div class="md:ml-64 p-4 md:p-8">
    <x-header title="Empresa" subtitle="Datos generales (solo lectura)" />
    @php
        $filas = [
            'RUC' => $empresa->ruc, 'Razón social' => $empresa->razon_social, 'Nombre comercial' => $empresa->nombre_comercial,
            'Dirección' => $empresa->direccion, 'Distrito' => $empresa->distrito, 'Provincia' => $empresa->provincia, 'Departamento' => $empresa->departamento,
            'Teléfono' => $empresa->telefono, 'Correo' => $empresa->email, 'Web' => $empresa->web,
            'Facebook' => $empresa->facebook, 'Instagram' => $empresa->instagram, 'TikTok' => $empresa->tiktok,
        ];
    @endphp
    <div class="bg-white rounded-lg shadow-md p-6 max-w-3xl">
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-3 text-sm">
            @foreach($filas as $etiqueta => $valor)
                <div><dt class="text-xs uppercase text-gray-500">{{ $etiqueta }}</dt><dd class="text-gray-900">{{ $valor ?: '—' }}</dd></div>
            @endforeach
        </dl>
    </div>
</div>
</body>
</html>

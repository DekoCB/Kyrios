<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preload" href="{{ asset('fonts/landing/figtree.woff2') }}" as="font" type="font/woff2" crossorigin>

        <!-- Font Awesome -->
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />

        <!-- Scripts -->
        @include('partials.tema-head')
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <style>
            @font-face{font-family:'Figtree';src:url('{{ asset('fonts/landing/figtree.woff2') }}') format('woff2');font-weight:300 900;font-display:swap}
            :root{--ink:#44413A;--y:#FAD000}
            *, *::before, *::after { box-sizing: border-box; }
            body { font-family: 'Figtree', system-ui, sans-serif; margin: 0; background:#fff; color:var(--ink); }

            .login-page { min-height: 100vh; display: grid; grid-template-columns: 1fr 1fr; }

            /* ── Panel izquierdo: marca (igual que la página de inicio) ── */
            .login-brand { position: relative; overflow: hidden; background:#fff; min-height:100vh; }
            .brand-logo { position:absolute; left:clamp(24px,4vw,56px); top:clamp(16px,2.4vw,30px); display:block; }
            .brand-logo img { width:clamp(96px,9vw,130px); height:auto; display:block; }
            .lamp { position:absolute; width:var(--w); height:calc(var(--w)*849/872);
                background:url('{{ asset('img/landing/a.webp') }}') no-repeat;
                background-size:calc(var(--w)*2048/872) auto;
                background-position:calc(var(--w)*-1100/872) calc(var(--w)*-4/872);
                animation:caer .95s cubic-bezier(.33,1,.68,1) backwards; }
            .lamp::before { content:''; position:absolute; bottom:calc(100% - 2px); height:3000px; left:50.1%; width:2.98%; transform:translateX(-50%); background:var(--c); }
            .lamp.l1 { --w:clamp(150px,17vw,250px); --c:#ccbcaa; left:calc(50% - 50px); top:calc(var(--top,0px)); background-position:calc(var(--w)*-1100/872) calc(var(--w)*-1028/872); animation-delay:.2s; }
            .lamp.l2 { --w:clamp(170px,19vw,280px); --c:#d58767; right:6%; top:calc(var(--top,0px)); animation-delay:.4s; }
            .lamp.l3 { --w:clamp(190px,21vw,310px); --c:#c88f6f; left:6%; top:calc(var(--top,0px)); background-position:calc(var(--w)*-76/872) calc(var(--w)*-4/872); animation-delay:.6s; }
            .lamp.l1 { top:2%; } .lamp.l2 { top:18%; } .lamp.l3 { top:6%; }
            @keyframes caer { from { transform:translateY(-110%); } to { transform:none; } }
            .brand-word { position:absolute; left:clamp(16px,2.6vw,40px); bottom:clamp(8px,2vh,28px); overflow:hidden; line-height:1.06; padding-bottom:.12em; }
            .brand-word span { display:block; font-weight:800; letter-spacing:-.04em; color:var(--y); font-size:clamp(80px,13.2vw,230px);
                animation:subir .9s cubic-bezier(.22,.8,.3,1) .15s backwards; }
            @keyframes subir { from { transform:translateY(105%); } to { transform:none; } }
            .brand-tag { position:absolute; left:clamp(24px,4vw,56px); bottom:calc(clamp(80px,13.2vw,230px)*1.06 + 28px); font-size:.95rem; color:var(--ink); max-width:300px; line-height:1.5; }
            @media (prefers-reduced-motion: reduce){ .lamp, .brand-word span { animation:none; } }

            /* ── Panel derecho: formulario ── */
            .login-form-panel { display:flex; flex-direction:column; justify-content:center; align-items:center; padding:3rem 2rem; background:#fff; position:relative; border-left:1.5px solid var(--ink); }
            .form-wrapper { width:100%; max-width:420px; }
            .form-card { background:transparent; border:0; box-shadow:none; padding:0; }
            .form-footer { margin-top:2.5rem; font-size:.78rem; color:#8a8576; }
            .mobile-brand { display:none; }

            /* Estilo común de formularios de acceso (gana a los estilos de cada vista) */
            .form-card .login-form-header { text-align:left; margin-bottom:2rem; }
            .form-card .login-form-header .welcome-icon { display:none; }
            .form-card .login-form-header h2 { font-size:2.1rem; font-weight:800; letter-spacing:-.035em; color:var(--ink); line-height:1.1; }
            .form-card .login-form-header p { color:#6b675b; font-size:.95rem; }
            .form-card .input-group label { color:var(--ink); font-weight:700; letter-spacing:0; }
            .form-card .input-group .input-wrap input { font-family:inherit; border:1.5px solid var(--ink); border-radius:0; background:#fff; color:var(--ink); }
            .form-card .input-group .input-wrap input:focus { border-color:var(--ink); background:#fffbe0; box-shadow:0 0 0 3px rgba(250,208,0,.45); }
            .form-card .input-group .input-wrap input:focus ~ .input-icon { color:var(--ink); }
            .form-card .input-group .input-wrap input::placeholder { color:#b9b5a8; }
            .form-card .login-btn { border:1.5px solid var(--ink); border-radius:0; background:transparent; color:var(--ink); box-shadow:none; font-family:inherit; font-weight:700; transition:background .25s,color .25s; }
            .form-card .login-btn::after { display:none; }
            .form-card .login-btn:hover { background:var(--y); border-color:var(--y); color:var(--ink); transform:none; box-shadow:none; }
            .form-card .forgot-link, .form-card .register-row a { color:var(--ink); font-weight:700; text-decoration:underline; text-decoration-color:var(--y); text-decoration-thickness:2px; text-underline-offset:3px; }
            .form-card .remember-check input[type="checkbox"] { accent-color:var(--ink); border-radius:0; }
            .form-card .login-divider::before, .form-card .login-divider::after { background:#e3dfd2; }
            .form-card .login-alert { border-radius:0; }

            /* ── Móvil ── */
            @media (max-width: 900px) {
                .login-page { grid-template-columns:1fr; }
                .login-brand { display:none; }
                .login-form-panel { border-left:0; justify-content:flex-start; padding-top:2rem; min-height:100vh; }
                .mobile-brand { display:block; position:relative; height:190px; margin:-2rem -2rem 1.5rem; overflow:hidden; }
                .mobile-brand img.logo { position:absolute; left:2rem; top:1.1rem; width:96px; z-index:2; }
                .mobile-brand .lamp { --w:130px; right:12%; top:14%; left:auto; background-position:calc(var(--w)*-1100/872) calc(var(--w)*-4/872); --c:#d58767; }
                .mobile-brand .lamp.m2 { --w:90px; --c:#ccbcaa; right:48%; top:-2%; background-position:calc(var(--w)*-1100/872) calc(var(--w)*-1028/872); animation-delay:.3s; }
            }
            @media (min-width: 901px) { .mobile-brand { display:none; } }

            /* ── Modo oscuro ── */
            .dark body, .dark .login-form-panel, .dark .login-brand { background:#14130f; }
            .dark .login-form-panel { border-left-color:#44413A; }
            .dark .brand-logo img, .dark .mobile-brand img.logo { filter:brightness(0) invert(1); }
            .dark .brand-tag, .dark .form-card .login-form-header h2, .dark .form-card .input-group label { color:#f3f0e6; }
            .dark .form-card .login-form-header p, .dark .remember-check span, .dark .register-row, .dark .form-footer { color:#a8a292; }
            .dark .form-card .input-group .input-wrap input { background:#27251f; border-color:#6b675b; color:#ece8dc; }
            .dark .form-card .input-group .input-wrap input:focus { border-color:var(--y); background:#2a2822; box-shadow:0 0 0 3px rgba(250,208,0,.2); }
            .dark .form-card .login-btn { border-color:var(--y); color:var(--y); background:transparent; }
            .dark .form-card .login-btn:hover { background:var(--y); color:#26241f; }
            .dark .form-card .forgot-link, .dark .form-card .register-row a { color:var(--y); }
            .tema-flotante { position: fixed; top: 14px; right: 14px; z-index: 60; }
        </style>
    </head>
    <body class="antialiased">
        @php $empresa = \App\Models\Empresa::instancia(); @endphp

        @include('partials.tema-toggle', ['clase' => 'tema-flotante'])
        <div class="login-page">
            {{-- ── Izquierda: marca, como la página de inicio ── --}}
            <div class="login-brand">
                <a href="/" class="brand-logo"><img src="{{ asset('img/landing/logo.png') }}" alt="{{ $empresa?->nombre_display ?? config('app.name') }}"></a>
                <div class="lamp l1"></div>
                <div class="lamp l2"></div>
                <div class="lamp l3"></div>
                <div class="brand-word"><span>kyrios</span></div>
            </div>

            {{-- ── Derecha: formulario ── --}}
            <div class="login-form-panel">
                <div class="form-wrapper">
                    <div class="mobile-brand">
                        <a href="/"><img class="logo" src="{{ asset('img/landing/logo.png') }}" alt="{{ $empresa?->nombre_display ?? config('app.name') }}"></a>
                        <div class="lamp m2"></div>
                        <div class="lamp"></div>
                    </div>

                    <div class="form-card">
                        {{ $slot }}
                    </div>

                    <div class="form-footer">
                        &copy; {{ date('Y') }} {{ $empresa?->nombre_display ?? config('app.name') }}. Todos los derechos reservados.
                    </div>
                </div>
            </div>
        </div>
    </body>
</html>
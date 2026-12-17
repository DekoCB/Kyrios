{{-- Encargado de proyectos: en las secciones de solo consulta se ocultan los botones de crear, editar y eliminar
     (el servidor igual los bloquea; esto solo evita mostrar acciones que no puede usar). --}}
<script data-solo-consulta>
(function () {
    const SECCIONES = ['/precios', '/tipo-cambio', '/catalogo/', '/catalogos', '/inventario/categorias', '/inventario/almacenes', '/inventario/productos',
                       '/traslados', '/notas-pedido', '/herramientas', '/cronograma', '/clientes'];
    const ruta = location.pathname.replace(/\/+$/, '') + '/';
    if (!SECCIONES.some(s => ruta.startsWith(s.endsWith('/') ? s : s + '/') || ruta === s + '/')) return;

    // Acciones que sí le corresponden aunque la sección sea de consulta
    const PERMITIDAS = /(realizar|reagendar|consultar-documento|\/clientes\/?$|\/clientes\/create|marcar|logout|buscar|sugerencias|exportar|pdf)/i;
    const TEXTO_ACCION = /^\s*(\+|nuevo|nueva|agregar|añadir|crear|editar|eliminar|borrar|guardar|registrar|importar|actualizar|desactivar|activar|restaurar|anular)\b/i;

    function ocultar() {
        const zona = document.querySelector('.md\\:ml-64') || document.body;
        zona.querySelectorAll('a[href]').forEach(a => {
            let p = ''; try { p = new URL(a.href, location.origin).pathname; } catch (e) { return; }
            if (/\/(create|edit)\/?$/.test(p) && !(/^\/clientes\/create/.test(p))) a.style.display = 'none';
        });
        zona.querySelectorAll('form').forEach(f => {
            const metodo = ((f.querySelector('input[name=_method]') || {}).value || f.method || 'get').toLowerCase();
            if (metodo === 'get') return;
            if (PERMITIDAS.test(f.getAttribute('action') || '')) return;
            f.style.display = 'none';
        });
        zona.querySelectorAll('button[type=button], button:not([type]), a').forEach(b => {
            if (b.closest('form')) return; // dentro de un formulario: ya se decidió arriba si se oculta o no
            if (TEXTO_ACCION.test(b.textContent || '') && !PERMITIDAS.test(b.getAttribute('href') || '')) {
                if (b.tagName === 'A' && /^\/(clientes\/create)/.test((() => { try { return new URL(b.href, location.origin).pathname; } catch (e) { return ''; } })())) return;
                b.style.display = 'none';
            }
        });
    }
    document.addEventListener('DOMContentLoaded', () => { ocultar(); setTimeout(ocultar, 400); });
})();
</script>

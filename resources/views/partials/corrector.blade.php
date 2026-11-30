{{-- Corrector ortográfico del navegador (español e inglés según los idiomas que la persona tenga activos en su navegador).
     Se activa en las áreas de texto y en los campos de texto libre; se apaga en códigos, correos, documentos, claves, números y similares.
     Un campo puede forzarlo con data-corrector o evitarlo con data-sin-corrector. --}}
<script>
    (function () {
        // Campos que no son texto escrito por una persona: códigos, documentos, contactos, claves, coordenadas…
        var SIN = /^(codigo|code|sku|ean|barra|barras|serie|serial|placa|email|correo|mail|dni|ruc|documento|doc|nro|numero|num|telefono|celular|whatsapp|fono|url|enlace|link|web|usuario|user|username|login|password|pass|clave|token|slug|hex|color|lat|lng|lon|latitud|longitud|ip|cuenta|cci|iban|swift|ref|referencia|buscar|search|q|filtro|fecha|hora|moneda|tc|id)$/;

        var vistos = new WeakSet();

        function revisar(el) {
            if (!el || vistos.has(el)) { return; }
            vistos.add(el);
            if (el.hasAttribute('data-sin-corrector') || el.readOnly || el.disabled) { el.spellcheck = false; return; }
            if (el.tagName === 'TEXTAREA' || el.hasAttribute('data-corrector')) { el.spellcheck = true; return; }
            var tipo = (el.getAttribute('type') || 'text').toLowerCase();
            var id = (el.name || '') + ' ' + (el.id || '') + ' ' + (el.getAttribute('autocomplete') || '');
            var modo = (el.getAttribute('inputmode') || '').toLowerCase();
            var esLibre = tipo === 'text' && !el.hasAttribute('pattern') && !/^(numeric|decimal|tel|email|url)$/.test(modo) && !id.toLowerCase().split(/[^a-z0-9]+/).some(function (palabra) { return SIN.test(palabra); });
            el.spellcheck = esLibre;
        }

        function recorrer(raiz) {
            if (raiz.nodeType !== 1) { return; }
            if (raiz.matches && raiz.matches('input, textarea')) { revisar(raiz); }
            raiz.querySelectorAll && raiz.querySelectorAll('input, textarea').forEach(revisar);
        }

        function iniciar() {
            recorrer(document.body);
            // Los campos que aparecen después (ventanas, filas nuevas, plantillas de Alpine) también se revisan
            new MutationObserver(function (cambios) {
                cambios.forEach(function (c) { c.addedNodes.forEach(recorrer); });
            }).observe(document.body, { childList: true, subtree: true });
        }

        if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', iniciar); } else { iniciar(); }
    })();
</script>

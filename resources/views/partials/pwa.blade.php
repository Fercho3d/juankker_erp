{{--
    App instalable (PWA): manifest, íconos, color de la barra y el service
    worker. Los botones con [data-instalar] aparecen sólo cuando el navegador
    ofrece instalarla (Chrome, Edge, Android) o en iPhone/iPad, donde se explica
    cómo agregarla a la pantalla de inicio.
--}}
<link rel="manifest" href="/manifest.json">
<link rel="icon" type="image/svg+xml" href="/pwa/icono.svg">
<link rel="apple-touch-icon" href="/pwa/apple-touch-icon.png">
<meta name="theme-color" content="{{ $colorBarra ?? '#4f46e5' }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Juancker">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<script>
    (() => {
        if ('serviceWorker' in navigator) {
            addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
        }
        const instalada = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
        const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        let aviso = null;
        const mostrar = (si) => document.querySelectorAll('[data-instalar]').forEach((b) => { b.hidden = ! si; });

        addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            aviso = e;
            mostrar(true);
        });
        addEventListener('appinstalled', () => { aviso = null; mostrar(false); });
        addEventListener('DOMContentLoaded', () => {
            if (ios && ! instalada) mostrar(true);
            document.querySelectorAll('[data-instalar]').forEach((b) => b.addEventListener('click', async () => {
                if (aviso) {
                    aviso.prompt();
                    await aviso.userChoice;
                    aviso = null;
                    mostrar(false);
                } else if (ios) {
                    alert(@js(__('Para instalarla en tu iPhone o iPad: en Safari toca el botón Compartir y luego "Agregar a la pantalla de inicio".')));
                }
            }));
        });
    })();
</script>

/*
 * Service worker de la app instalable. Sólo guarda lo estático (estilos,
 * scripts, íconos) y la página "sin conexión": las pantallas del ERP traen
 * datos de la empresa y nunca se guardan en el dispositivo.
 */
const VERSION = 'juancker-v1';
const PRECARGA = ['/offline.html', '/pwa/icono-192.png', '/pwa/icono.svg'];

self.addEventListener('install', (e) => {
    e.waitUntil(caches.open(VERSION).then((c) => c.addAll(PRECARGA)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
    e.waitUntil(caches.keys()
        .then((llaves) => Promise.all(llaves.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
        .then(() => self.clients.claim()));
});

const esEstatico = (url) => url.origin === self.location.origin && /^\/(css|js|pwa)\//.test(url.pathname);

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);

    // Pantallas: siempre de la red; sin red, el aviso
    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
        return;
    }

    // Estáticos: lo guardado al instante y se refresca por detrás
    if (esEstatico(url)) {
        e.respondWith(caches.open(VERSION).then(async (c) => {
            const guardado = await c.match(req);
            const deRed = fetch(req).then((r) => {
                if (r.ok) c.put(req, r.clone());
                return r;
            }).catch(() => guardado);
            return guardado || deRed;
        }));
    }
});

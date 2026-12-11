// Service Worker del sistema VAMER / SOLDYMEG.
// Solo existe para que el sistema sea instalable como aplicación
// (PWA). NO guarda páginas ni respuestas de la API: todo lo
// dinámico siempre va a la red. Solo los archivos estáticos
// (css/js/imágenes de /admin/assets/) se guardan para que la
// app abra más rápido; si cambia un archivo, la red manda.
const CACHE = 'vamer-admin-v2'; // v2: 2026-12-09 adaptación móvil (nuevo dashboard.css)

self.addEventListener('install', (e) => {
  self.skipWaiting();
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return; // POST y demás: directo a la red.
  const url = new URL(req.url);
  const esEstatico = url.origin === self.location.origin
    && url.pathname.startsWith('/admin/assets/');
  if (!esEstatico) return; // páginas y API: siempre a la red, sin caché.
  e.respondWith(
    caches.open(CACHE).then((cache) =>
      cache.match(req).then((hit) => {
        const red = fetch(req).then((res) => {
          if (res && res.ok) cache.put(req, res.clone());
          return res;
        }).catch(() => hit);
        return hit || red;
      })
    )
  );
});

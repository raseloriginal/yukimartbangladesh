// The installed app. Scripts, fonts and pictures are kept on the phone, so pages open faster.
// Pages themselves are never kept: they hold names and amounts. Without internet the offline page is shown.
const CACHE = `yukimart-${new URL(location.href).searchParams.get('v')}`;
const KEEP = /^\/(build|images|storage)\//;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.add(new Request('/offline', { cache: 'reload' }))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys()
        .then((names) => Promise.all(names.filter((name) => name.startsWith('yukimart-') && name !== CACHE).map((name) => caches.delete(name))))
        // The page is asked for at once, while this script is still starting.
        .then(() => self.registration.navigationPreload?.enable())
        .then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== location.origin) return;
    if (request.mode === 'navigate') {
        event.respondWith(Promise.resolve(event.preloadResponse).then((early) => early ?? fetch(request)).catch(() => caches.match('/offline', { cacheName: CACHE })));
    } else if (KEEP.test(url.pathname)) {
        event.respondWith(caches.open(CACHE).then(async (cache) => {
            const kept = await cache.match(request);
            if (kept) return kept;
            const reply = await fetch(request);
            if (reply.status === 200) cache.put(request, reply.clone()).catch(() => {}); // a full phone still works
            return reply;
        }));
    }
});

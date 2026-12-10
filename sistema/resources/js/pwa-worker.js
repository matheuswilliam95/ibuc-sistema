/* offlineVersion is prepended by the public worker route. */
const cachePrefix = 'ibuc-offline-';
const cacheName = cachePrefix + offlineVersion;
const offlineUrl = '/sem-conexao';

self.addEventListener('install', event => {
    event.waitUntil((async () => {
        const response = await fetch(offlineUrl, { credentials: 'omit', cache: 'no-store', redirect: 'error' });
        if (!response.ok || response.headers.get('X-IBUC-Offline') !== 'public') {
            throw new Error('A tela pública sem conexão está indisponível.');
        }

        const cache = await caches.open(cacheName);
        await cache.put(offlineUrl, response);
    })());
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const versions = await caches.keys();
        await Promise.all(versions.filter(name => name.startsWith(cachePrefix) && name !== cacheName).map(name => caches.delete(name)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', event => {
    const request = event.request;
    if (request.method !== 'GET' || request.mode !== 'navigate') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin || url.searchParams.has('signature') || url.pathname.endsWith('/baixar')) return;

    event.respondWith(fetch(request).catch(async () => {
        const cache = await caches.open(cacheName);
        return await cache.match(offlineUrl) ?? Response.error();
    }));
});

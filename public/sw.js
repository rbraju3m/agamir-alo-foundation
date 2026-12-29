/*
 * Lets the application be installed and open quickly. It keeps only the files of the application itself (scripts,
 * styles, fonts) and one page that says there is no internet. Pages with data of members or money are never kept,
 * because a phone can be shared or lost.
 *
 * Change VERSION when offline.html or the icon changes.
 */
const VERSION = '2';
const PAGE = `page-${VERSION}`;
const FILES = 'files';
const OFFLINE = '/offline.html';
/** Files of old versions go once there are more than this. */
const MOST = 300;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(PAGE)
            .then((cache) => cache.addAll([OFFLINE, '/icons/logo-192.png']))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((names) =>
                Promise.all(names.filter((name) => name !== PAGE && name !== FILES).map((name) => caches.delete(name))),
            )
            .then(() => self.clients.claim()),
    );
});

/** The names of built files change with their content, so a kept one is never out of date. */
async function builtFile(request) {
    const cache = await caches.open(FILES);
    const kept = await cache.match(request);

    if (kept) {
        return kept;
    }

    const answer = await fetch(request);

    if (answer.ok) {
        await cache.put(request, answer.clone());
        const all = await cache.keys();
        await Promise.all(all.slice(0, Math.max(0, all.length - MOST)).map((old) => cache.delete(old)));
    }

    return answer;
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    // Safari asks for sound in pieces, which a kept file cannot answer.
    if (url.pathname.endsWith('.mp3')) {
        return;
    }

    if (url.pathname.startsWith('/build/assets/')) {
        event.respondWith(builtFile(request));
    } else if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE)));
    } else if (url.pathname === '/icons/logo-192.png') {
        event.respondWith(caches.match(request).then((kept) => kept ?? fetch(request)));
    }
});

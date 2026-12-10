/*
 * Service de l'application installée (M2E Attestations).
 * Les pages passent toujours par le réseau (données à jour, session vérifiée) ;
 * seuls les fichiers statiques sont gardés en cache, et une page « hors connexion » s'affiche sans réseau.
 */
var CACHE = 'm2e-v1';
var STATIQUES = ['hors-ligne.html', 'assets/style.css', 'assets/logo-m2e.png', 'assets/icone-192.png'];

self.addEventListener('install', function (e) {
    e.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll(STATIQUES); }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (e) {
    e.waitUntil(caches.keys().then(function (cles) {
        return Promise.all(cles.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (e) {
    var req = e.request;
    if (req.method !== 'GET' || new URL(req.url).origin !== self.location.origin) { return; }
    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).catch(function () { return caches.match('hors-ligne.html'); }));
        return;
    }
    if (/\/assets\//.test(new URL(req.url).pathname)) {
        // Fichiers statiques : réponse immédiate depuis le cache, mise à jour en arrière-plan.
        e.respondWith(caches.open(CACHE).then(function (c) {
            return c.match(req).then(function (enCache) {
                var reseau = fetch(req).then(function (r) { if (r.ok) { c.put(req, r.clone()); } return r; });
                return enCache || reseau;
            });
        }));
    }
});

// Service worker de l'appli Cartes Cadeaux.
// But : afficher une carte déjà consultée quand le réseau manque (caisse en sous-sol).
// Incrémenter VERSION à chaque déploiement pour purger les anciennes copies.

const VERSION = 'cartes-v10';
const CACHE_STATIQUE = 'cartes-statique-' + VERSION;
const CACHE_PAGES = 'cartes-pages-' + VERSION;
const MAX_PAGES = 30;

const STATIQUES = [
  './assets/style.css',
  './assets/app.js',
  './assets/icon-192-v2.png',
  './assets/icon-512-v2.png',
  './manifest.json'
];

// Pages jamais mises en cache (connexion, déconnexion, comptes)
const EXCLUES = ['login.php', 'deconnexion.php', 'mot-de-passe-oublie.php',
  'reinitialiser-mot-de-passe.php', 'supprimer-compte.php', 'compte-supprime.php'];

self.addEventListener('install', (evenement) => {
  evenement.waitUntil(
    caches.open(CACHE_STATIQUE)
      .then((cache) => cache.addAll(STATIQUES))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (evenement) => {
  evenement.waitUntil(
    caches.keys()
      .then((noms) => Promise.all(
        noms.filter((n) => n !== CACHE_STATIQUE && n !== CACHE_PAGES)
          .map((n) => caches.delete(n))
      ))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (evenement) => {
  const requete = evenement.request;
  if (requete.method !== 'GET') {
    return;
  }
  const url = new URL(requete.url);
  if (url.origin !== self.location.origin) {
    return;
  }

  const nom = url.pathname.split('/').pop();

  if (url.pathname.includes('/assets/') || nom === 'manifest.json') {
    evenement.respondWith(cacheDAbord(requete));
    return;
  }

  if (requete.mode === 'navigate' && !EXCLUES.includes(nom)) {
    evenement.respondWith(reseauDAbord(requete));
  }
});

async function cacheDAbord(requete) {
  const enCache = await caches.match(requete);
  if (enCache) {
    return enCache;
  }
  const reponse = await fetch(requete);
  if (reponse.ok) {
    const cache = await caches.open(CACHE_STATIQUE);
    cache.put(requete, reponse.clone());
  }
  return reponse;
}

async function reseauDAbord(requete) {
  try {
    const reponse = await fetch(requete);
    if (reponse.ok) {
      const cache = await caches.open(CACHE_PAGES);
      await cache.put(requete, reponse.clone());
      await limiter(cache);
    }
    return reponse;
  } catch (e) {
    const enCache = await caches.match(requete);
    return enCache || pageHorsLigne();
  }
}

async function limiter(cache) {
  const cles = await cache.keys();
  if (cles.length > MAX_PAGES) {
    await Promise.all(cles.slice(0, cles.length - MAX_PAGES).map((cle) => cache.delete(cle)));
  }
}

function pageHorsLigne() {
  const html = '<!doctype html><html lang="fr"><head><meta charset="utf-8">'
    + '<meta name="viewport" content="width=device-width, initial-scale=1">'
    + '<title>Hors ligne</title></head>'
    + '<body style="background:#1e1e2e;color:#e8e8ef;font-family:system-ui,sans-serif;'
    + 'padding:32px 24px;text-align:center">'
    + '<h1 style="font-size:1.3rem">Hors ligne</h1>'
    + '<p style="color:#9a9ab0;line-height:1.6">Cette page n\'a pas encore été consultée '
    + 'avec le réseau. Ouvrez une carte une première fois pour la garder disponible.</p>'
    + '</body></html>';
  return new Response(html, {
    status: 200,
    headers: { 'Content-Type': 'text/html; charset=utf-8' }
  });
}

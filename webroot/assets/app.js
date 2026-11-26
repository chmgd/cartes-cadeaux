// Service worker : garde en mémoire les pages déjà consultées pour l'affichage hors ligne.
if ('serviceWorker' in navigator) {
  window.addEventListener('load', function () {
    navigator.serviceWorker.register('sw.js').catch(function () {});
  });
}

// Bandeau d'avertissement : hors ligne, les soldes affichés peuvent être périmés.
function majEtatReseau() {
  var bandeau = document.getElementById('offline-banner');
  if (!navigator.onLine) {
    if (!bandeau) {
      bandeau = document.createElement('div');
      bandeau.id = 'offline-banner';
      bandeau.className = 'offline-banner';
      bandeau.textContent = 'Hors ligne : les soldes affichés peuvent être périmés.';
      document.body.appendChild(bandeau);
    }
  } else if (bandeau) {
    bandeau.remove();
  }
}
window.addEventListener('offline', majEtatReseau);
window.addEventListener('online', majEtatReseau);
majEtatReseau();

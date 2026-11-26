// Lecture d'un code-barres avec la caméra, pour remplir le numéro de carte.
// S'appuie sur l'API BarcodeDetector. Si le navigateur ne la propose pas,
// le bouton est retiré : aucune erreur visible pour l'utilisateur.

(function () {
  var bouton = document.querySelector('[data-scan]');
  if (!bouton) {
    return;
  }
  if (!('BarcodeDetector' in window) || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    bouton.hidden = true;
    return;
  }

  var champ = document.querySelector('input[name="' + bouton.dataset.cible + '"]');
  if (!champ) {
    bouton.hidden = true;
    return;
  }

  var formats = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf'];
  if (typeof BarcodeDetector.getSupportedFormats === 'function') {
    BarcodeDetector.getSupportedFormats().then(function (supportes) {
      formats = formats.filter(function (f) { return supportes.indexOf(f) !== -1; });
    }).catch(function () {});
  }

  var voile = document.createElement('div');
  voile.className = 'scan-voile';
  voile.hidden = true;

  var cadre = document.createElement('div');
  cadre.className = 'scan-cadre';

  var video = document.createElement('video');
  video.className = 'scan-video';
  video.setAttribute('playsinline', '');
  video.muted = true;

  var statut = document.createElement('p');
  statut.className = 'scan-statut';
  statut.textContent = 'Placez le code-barres devant la caméra.';

  var annuler = document.createElement('button');
  annuler.type = 'button';
  annuler.className = 'btn';
  annuler.textContent = 'Annuler';

  cadre.appendChild(video);
  cadre.appendChild(statut);
  cadre.appendChild(annuler);
  voile.appendChild(cadre);
  document.body.appendChild(voile);

  var flux = null;
  var minuterie = null;
  var detecteur = null;

  function arreter() {
    if (minuterie !== null) {
      clearInterval(minuterie);
      minuterie = null;
    }
    if (flux) {
      flux.getTracks().forEach(function (piste) { piste.stop(); });
      flux = null;
    }
    video.srcObject = null;
    voile.hidden = true;
  }

  function demarrerDetection() {
    if (!detecteur) {
      try {
        detecteur = new BarcodeDetector({ formats: formats });
      } catch (e) {
        statut.textContent = 'Lecture impossible sur cet appareil.';
        return;
      }
    }
    minuterie = setInterval(function () {
      if (video.readyState < 2) {
        return;
      }
      detecteur.detect(video).then(function (codes) {
        if (codes && codes.length > 0 && codes[0].rawValue) {
          champ.value = String(codes[0].rawValue).replace(/\s+/g, '');
          champ.dispatchEvent(new Event('input', { bubbles: true }));
          arreter();
        }
      }).catch(function () {});
    }, 350);
  }

  bouton.addEventListener('click', function () {
    voile.hidden = false;
    statut.textContent = 'Ouverture de la caméra…';
    navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } } })
      .then(function (s) {
        flux = s;
        video.srcObject = s;
        return video.play();
      })
      .then(function () {
        statut.textContent = 'Placez le code-barres devant la caméra.';
        demarrerDetection();
      })
      .catch(function (err) {
        statut.textContent = (err && err.name === 'NotAllowedError')
          ? 'Accès à la caméra refusé. Saisissez le numéro à la main.'
          : 'Caméra indisponible. Saisissez le numéro à la main.';
      });
  });

  annuler.addEventListener('click', arreter);
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') {
      arreter();
    }
  });
})();

// Polling live timing — met à jour météo, état de piste et tours toutes les 30 s
// Chargé uniquement quand la session est live ou à venir (cf. livetiming.php)
(function () {
  const countdown  = document.getElementById('livetiming-countdown');
  const sessionKey = countdown ? parseInt(countdown.dataset.sessionKey, 10) : 0;
  if (!sessionKey) return;

  // Mode démo : data-demo contient les paramètres déjà validés côté serveur
  // (ex. "demo=live&piste=sc&tour=12") pour que l'API renvoie les mêmes données simulées
  const demoQuery = countdown.dataset.demo || '';
  const url = 'api/livetiming_status.php?session_key=' + sessionKey +
              (demoQuery ? '&' + demoQuery : '');

  const elLaps       = document.getElementById('lt-laps');
  const elLapsBar    = document.getElementById('lt-laps-bar');
  const elFlagPanel  = document.getElementById('lt-flag-panel');
  const elTrackState = document.getElementById('lt-track-status');
  const elTrackTemp  = document.getElementById('lt-track-temp');
  const elAirTemp    = document.getElementById('lt-air-temp');
  const elHumidity   = document.getElementById('lt-humidity');
  const elWind       = document.getElementById('lt-wind');
  const elStale      = document.getElementById('lt-stale');

  // Classes d'état de piste connues (renvoyées par l'API)
  const TRACK_CLASSES = ['track-status--green', 'track-status--yellow', 'track-status--red'];

  // Pulsation (≈ 600 ms) sur une valeur qui vient de changer — cf. .pulse dans style.css
  function pulser(node) {
    node.classList.remove('pulse');
    void node.offsetWidth;
    node.classList.add('pulse');
  }
  function ecrire(node, texte) {
    if (!node || node.textContent === texte) return;
    node.textContent = texte;
    pulser(node);
  }

  function fmt(val, unit) {
    return val !== null && val !== undefined ? val + unit : '—';
  }

  async function refresh() {
    try {
      const res = await fetch(url, { headers: { Accept: 'application/json' } });
      if (!res.ok) return;
      const json = await res.json();
      if (json.error || !json.data) return;

      const d = json.data;

      ecrire(elTrackTemp, fmt(d.track_temp, ' °C'));
      ecrire(elAirTemp,   fmt(d.air_temp, ' °C'));
      ecrire(elHumidity,  fmt(d.humidity, ' %'));
      ecrire(elWind,      fmt(d.wind_speed, ' km/h'));

      if (elTrackState && elTrackState.textContent.trim() !== d.track_status) {
        elTrackState.textContent = d.track_status;
        if (elFlagPanel) pulser(elFlagPanel);
      }
      if (elFlagPanel && TRACK_CLASSES.includes(d.track_status_class)) {
        elFlagPanel.classList.remove(...TRACK_CLASSES);
        elFlagPanel.classList.add(d.track_status_class);
      }

      ecrire(elLaps, (d.current_lap ?? '—') + ' / ' + (d.total_laps ?? '—'));
      // OpenF1 ne répond plus : le serveur renvoie sa dernière copie, datée
      if (elStale) {
        if (d.stale_since) {
          const date = new Date(d.stale_since);
          const pad = (n) => String(n).padStart(2, '0');
          elStale.textContent = 'OpenF1 ne répond pas pour le moment. Affichage des données du ' +
            pad(date.getDate()) + '/' + pad(date.getMonth() + 1) + ' à ' +
            pad(date.getHours()) + ':' + pad(date.getMinutes()) + '.';
          elStale.hidden = false;
        } else {
          elStale.hidden = true;
        }
      }

      if (elLapsBar && d.total_laps) {
        elLapsBar.max   = d.total_laps;
        elLapsBar.value = d.current_lap || 0;
      }
    } catch (_) {
      // Silencieux : on réessaie au prochain tick
    }
  }

  setInterval(refresh, 30_000);

  // Bouton « Actualiser » : rafraîchit tout de suite le statut, et le classement
  // (script/classement.js écoute l'événement f1:refresh)
  const bouton = document.querySelector('[data-refresh]');
  if (bouton) {
    bouton.hidden = false;
    bouton.addEventListener('click', async () => {
      bouton.disabled = true;
      bouton.setAttribute('aria-busy', 'true');
      document.dispatchEvent(new CustomEvent('f1:refresh'));
      await refresh();
      bouton.disabled = false;
      bouton.removeAttribute('aria-busy');
    });
  }
})();

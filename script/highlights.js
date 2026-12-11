// Faits marquants d'une course (page d'un Grand Prix) : meilleur tour, vitesse de pointe,
// arrêt le plus rapide, dépassements. Chargés depuis api/race_highlights.php quand le bloc
// de la course est ouvert (tout de suite s'il l'est déjà), à la place des emplacements gris.
(function () {
  const sections = document.querySelectorAll('[data-highlights]');
  if (!sections.length) return;

  const virgule = (n, d) => n.toFixed(d).replace('.', ',');

  function tempsTour(s) {
    const min = Math.floor(s / 60);
    const sec = (s - min * 60).toFixed(3).padStart(6, '0');
    return min > 0 ? min + ':' + sec : sec;
  }

  // Pastille pilote : barre d'écurie + acronyme (nom complet lu par les lecteurs d'écran)
  function pilote(f) {
    const span = document.createElement('span');
    span.className = 'hl-driver';
    if (f.team_colour) span.dataset.teamColour = f.team_colour;
    const barre = document.createElement('span');
    barre.className = 'st-team-bar';
    barre.setAttribute('aria-hidden', 'true');
    const acr = document.createElement('strong');
    acr.textContent = f.acronym;
    acr.title = f.name + (f.team ? ', ' + f.team : '');
    const nom = document.createElement('span');
    nom.className = 'visually-hidden';
    nom.textContent = ' (' + f.name + ')';
    span.append(barre, acr, nom);
    return span;
  }

  // Valeur principale + détail (pilote et contexte) pour chaque fait
  const RENDUS = {
    fastest_lap: (f) => [tempsTour(f.time), ', tour ' + f.lap],
    top_speed: (f) => [f.speed + ' km/h', ', au piège à vitesse'],
    fastest_stop: (f) => [virgule(f.duration, 1) + ' s',
      ', tour ' + f.lap + (f.kind === 'stop' ? ', temps à l’arrêt' : ', dans la voie des stands')],
    overtakes: (f) => [String(f.count), ''],
  };

  function remplir(section, data) {
    section.querySelectorAll('[data-fait]').forEach((bloc) => {
      const cle = bloc.dataset.fait;
      const f = data[cle];
      const valeur = bloc.querySelector('.hl-value');
      const detail = bloc.querySelector('.hl-detail');
      if (!f) {
        valeur.textContent = '—';
        detail.textContent = 'Donnée indisponible';
        return;
      }
      const [texte, suite] = RENDUS[cle](f);
      valeur.textContent = texte;
      detail.replaceChildren();
      if (cle === 'overtakes') {
        if (f.driver_number) {
          detail.append('dont ' + f.driver_count + ' par ', pilote(f));
        }
        return;
      }
      detail.append(pilote(f), suite);
    });
    section.querySelector('.highlights-grid').removeAttribute('aria-busy');
    if (window.f1CouleursEcuries) window.f1CouleursEcuries(section);
  }

  async function charger(section) {
    if (section.dataset.charge) return;
    section.dataset.charge = '1';
    try {
      const res = await fetch('api/race_highlights.php?session_key=' + encodeURIComponent(section.dataset.sessionKey),
        { headers: { Accept: 'application/json' } });
      const json = await res.json();
      if (!res.ok || json.error || !json.data) throw new Error(json.error || 'Erreur');
      remplir(section, json.data);
    } catch (_) {
      section.querySelector('.highlights-grid').hidden = true;
      const erreur = section.querySelector('.highlights-error');
      erreur.textContent = 'Les faits marquants n’ont pas pu être chargés. Rechargez la page pour réessayer.';
      erreur.hidden = false;
    }
  }

  sections.forEach((section) => {
    const details = section.closest('details');
    if (!details || details.open) {
      charger(section);
    } else {
      details.addEventListener('toggle', () => { if (details.open) charger(section); }, { once: false });
    }
  });
})();

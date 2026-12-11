// Classement du live timing (mode démo pour l'instant).
// Vue essentielle : position, pilote, écart, pneu. Toucher une ligne déplie les
// détails (tours, secteurs, relais, arrêts) — <details> natif, accessible au clavier.
// Mise à jour toutes les 10 s ; les lignes sont réutilisées (clé : numéro de pilote)
// pour garder les détails ouverts d'un rafraîchissement à l'autre, et comparées à
// l'état précédent pour signaler les changements par une brève pulsation.
(function () {
  const panel = document.querySelector('[data-classification]');
  if (!panel) return;

  const list    = panel.querySelector('.standings');
  const errorEl = panel.querySelector('.standings-error');
  const sessionKey = parseInt(panel.dataset.sessionKey, 10);
  if (!list || !sessionKey) return;

  const demoQuery = panel.dataset.demo || '';
  const url = 'api/livetiming_classification.php?session_key=' + sessionKey + (demoQuery ? '&' + demoQuery : '');
  const POLL_MS = 10_000;

  const PNEUS = {
    SOFT: ['S', 'tendres'], MEDIUM: ['M', 'mediums'], HARD: ['H', 'durs'],
    INTERMEDIATE: ['I', 'intermédiaires'], WET: ['W', 'pluie'],
  };

  const lignes = new Map(); // numéro de pilote → { li, refs }
  const precedent = new Map(); // numéro de pilote → dernier état reçu (pour la pulsation)

  // ---------- Formatage ----------
  function tempsTour(s) {
    if (typeof s !== 'number') return '—';
    const min = Math.floor(s / 60);
    const sec = (s - min * 60).toFixed(3).padStart(6, '0');
    return min > 0 ? min + ':' + sec : sec;
  }
  function ecart(row) {
    if (row.position === 1) return 'Leader';
    if (typeof row.gap_to_leader === 'number') return '+' + row.gap_to_leader.toFixed(3);
    return row.gap_to_leader || '—';
  }
  function secteur(s) {
    return typeof s === 'number' ? s.toFixed(3) : '—';
  }

  // ---------- Couleur d'écurie lisible dans le thème actif (≥ 3:1 sur la surface) ----------
  function rgb(hex) {
    const n = parseInt(hex.slice(1), 16);
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
  }
  function luminance([r, g, b]) {
    const f = (c) => { c /= 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
    return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
  }
  function contraste(a, b) {
    const [l1, l2] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (l1 + 0.05) / (l2 + 0.05);
  }
  function surface() {
    const m = getComputedStyle(panel).backgroundColor.match(/\d+/g);
    return m ? m.slice(0, 3).map(Number) : [255, 255, 255];
  }
  function couleurLisible(hex) {
    if (!/^#[0-9a-f]{6}$/i.test(hex || '')) return null;
    const fond = surface();
    const sombre = luminance(fond) < 0.2;
    let c = rgb(hex);
    // Éclaircit (thème sombre) ou assombrit (thème clair) jusqu'à 3:1
    for (let i = 0; i < 20 && contraste(c, fond) < 3; i++) {
      c = c.map((v) => Math.round(sombre ? v + (255 - v) * 0.12 : v * 0.88));
    }
    return 'rgb(' + c.join(',') + ')';
  }
  function appliquerCouleurs() {
    lignes.forEach(({ li }) => {
      const c = couleurLisible(li.dataset.teamColour);
      if (c) li.style.setProperty('--team', c); // CSSOM : autorisé par la CSP
    });
  }

  // ---------- Construction d'une ligne ----------
  function el(tag, className, text) {
    const n = document.createElement(tag);
    if (className) n.className = className;
    if (text !== undefined) n.textContent = text;
    return n;
  }

  function badgePneu(compound) {
    const [lettre, nom] = PNEUS[compound] || ['?', 'inconnus'];
    const b = el('span', 'tyre tyre--' + (compound || 'unknown').toLowerCase());
    b.append(el('span', null, lettre));
    b.setAttribute('aria-hidden', 'true');
    return [b, el('span', 'visually-hidden', 'Pneus ' + nom)];
  }

  function detail(dl, label) {
    const d = el('div');
    const dd = el('dd');
    d.append(el('dt', null, label), dd);
    dl.append(d);
    return dd;
  }

  function creerLigne(row) {
    const li = el('li', 'standing');
    li.dataset.driver = String(row.driver_number);

    const det = el('details');
    const sum = el('summary');
    const pos = el('span', 'st-pos');
    const driver = el('span', 'st-driver');
    const bar = el('span', 'st-team-bar');
    bar.setAttribute('aria-hidden', 'true');
    const acr = el('strong', 'st-acronym');
    const name = el('span', 'st-name');
    driver.append(bar, acr, name);
    const gap = el('span', 'st-gap');
    const tyre = el('span', 'st-tyre');
    sum.append(pos, driver, gap, tyre);

    const dl = el('dl', 'st-details');
    const refs = {
      pos, acr, name, gap, tyre,
      team: detail(dl, 'Écurie'),
      last: detail(dl, 'Dernier tour'),
      best: detail(dl, 'Meilleur tour'),
      sectors: detail(dl, 'Secteurs du dernier tour'),
      interval: detail(dl, 'Écart avec le pilote devant'),
      stints: detail(dl, 'Relais'),
      pits: detail(dl, 'Arrêts au stand'),
    };

    det.append(sum, dl);
    li.append(det);
    return { li, refs };
  }

  function majLigne({ li, refs }, row) {
    refs.pos.textContent = row.position ?? '—';
    refs.acr.textContent = row.acronym || String(row.driver_number);
    refs.name.textContent = row.name;
    refs.gap.textContent = ecart(row);

    const ageTexte = row.tyre_age !== null && row.tyre_age !== undefined ? String(row.tyre_age) : '';
    const age = el('span', 'st-tyre-age', ageTexte);
    if (ageTexte) age.setAttribute('aria-label', ageTexte + ' tours');
    refs.tyre.replaceChildren(...badgePneu(row.compound), age);

    refs.team.textContent = row.team || '—';
    refs.last.textContent = tempsTour(row.last_lap);
    refs.best.textContent = tempsTour(row.best_lap);
    if (row.has_overall_best) refs.best.append(el('span', 'st-best-flag', 'Meilleur tour en piste'));
    li.classList.toggle('has-best', !!row.has_overall_best);

    refs.sectors.replaceChildren(...(row.sectors || []).map((s, i) =>
      el('span', 'st-sector', 'S' + (i + 1) + ' ' + secteur(s))));
    if (!row.sectors || !row.sectors.length) refs.sectors.textContent = '—';

    refs.interval.textContent = row.position === 1 ? '—'
      : (typeof row.interval === 'number' ? '+' + row.interval.toFixed(3) : '—');

    refs.stints.replaceChildren(...(row.stints || []).map((s) => {
      const chip = el('span', 'st-stint');
      chip.append(...badgePneu(s.compound), el('span', null, s.laps + (s.laps > 1 ? ' tours' : ' tour')));
      return chip;
    }));
    if (!row.stints || !row.stints.length) refs.stints.textContent = '—';

    refs.pits.textContent = row.pit_count
      ? row.pit_count + ' (dernier au tour ' + row.last_pit_lap + ')'
      : 'Aucun';

    li.dataset.teamColour = row.team_colour || '';
  }

  // ---------- Pulsation sur changement ----------
  // Rejoue une brève animation CSS (≈ 600 ms) sur l'élément modifié.
  // Désactivée par la CSS si prefers-reduced-motion est actif.
  function pulser(node, variante) {
    const classe = 'pulse' + (variante ? ' pulse--' + variante : '');
    node.classList.remove('pulse', 'pulse--best', 'pulse--pit', 'pulse--up', 'pulse--down');
    void node.offsetWidth; // relance l'animation si elle était déjà en cours
    node.classList.add(...classe.split(' '));
  }

  function comparer(ligne, row) {
    const avant = precedent.get(row.driver_number);
    precedent.set(row.driver_number, {
      position: row.position, best: row.best_lap, overall: !!row.has_overall_best,
      pits: row.pit_count, compound: row.compound,
    });
    if (!avant) return; // premier affichage : rien à signaler

    const { li, refs } = ligne;
    const summary = li.querySelector('summary');

    // Changement de position : toute la ligne
    if (row.position !== avant.position && row.position && avant.position) {
      pulser(summary, row.position < avant.position ? 'up' : 'down');
    }
    // Nouveau meilleur tour en piste : pilote ; meilleur tour personnel : cellule des détails
    if (row.has_overall_best && !avant.overall) {
      pulser(refs.acr.parentElement, 'best');
    }
    if (typeof row.best_lap === 'number' && row.best_lap !== avant.best) {
      pulser(refs.best, 'best');
    }
    // Arrêt au stand : cellule du pneu
    if (row.pit_count > avant.pits || row.compound !== avant.compound) {
      pulser(refs.tyre, 'pit');
    }
  }

  // ---------- Rendu ----------
  function rendre(rows) {
    // Premier rendu : on retire les squelettes
    list.querySelectorAll('.standing--skeleton').forEach((n) => n.remove());
    list.removeAttribute('aria-busy');

    const vus = new Set();
    rows.forEach((row) => {
      let ligne = lignes.get(row.driver_number);
      if (!ligne) {
        ligne = creerLigne(row);
        lignes.set(row.driver_number, ligne);
      }
      majLigne(ligne, row);
      comparer(ligne, row);
      list.append(ligne.li); // replace dans l'ordre du classement (détails ouverts conservés)
      vus.add(row.driver_number);
    });

    lignes.forEach((ligne, n) => {
      if (!vus.has(n)) { ligne.li.remove(); lignes.delete(n); precedent.delete(n); }
    });
    appliquerCouleurs();
  }

  async function charger() {
    try {
      const res = await fetch(url, { headers: { Accept: 'application/json' } });
      const json = await res.json();
      if (!res.ok || json.error || !Array.isArray(json.data)) throw new Error(json.error || 'Erreur');
      rendre(json.data);
      errorEl.hidden = true;
    } catch (_) {
      if (!lignes.size) {
        errorEl.textContent = 'Le classement n’a pas pu être chargé. Nouvel essai dans 10 secondes.';
        errorEl.hidden = false;
      }
    }
  }

  // Changement de thème : on recalcule les couleurs d'écurie
  new MutationObserver(appliquerCouleurs).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', appliquerCouleurs);

  charger();
  if (panel.dataset.poll === '1') setInterval(charger, POLL_MS);
  document.addEventListener('f1:refresh', charger); // bouton « Actualiser »
})();

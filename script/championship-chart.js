// Graphique de l'évolution du championnat (championship.php, SVG rendu par le serveur).
// - Choix des pilotes mis en avant sans recharger : chaque pilote garde sa couleur
//   (emplacement 1 à 8) tant qu'il reste choisi ; 8 au plus ; l'adresse suit le choix.
// - Survol (ou flèches gauche / droite au clavier) : ligne verticale sur la manche la plus
//   proche et infobulle avec les points des pilotes mis en avant (les 5 premiers sinon).
// Les textes viennent des attributs du SVG et sont insérés avec textContent.
// Éléments SVG : pas de propriété .hidden (réservée au HTML), d'où toggleAttribute('hidden').
(function () {
  const form = document.querySelector('[data-evo-form]');
  const zone = document.querySelector('[data-evo-graphique]');
  const svg = zone ? zone.querySelector('.evo-chart') : null;
  if (!form || !svg) return;

  const MAX = 8;
  const NS = 'http://www.w3.org/2000/svg';
  const d = svg.dataset;
  const [gauche, droite, haut, bas, max] = ['gauche', 'droite', 'haut', 'bas', 'max'].map((k) => Number(d[k]));
  const manches = d.manches.split('|');
  const noms = d.noms.split('|');
  const n = manches.length;
  const x = (i) => gauche + (n > 1 ? (i * (droite - gauche)) / (n - 1) : (droite - gauche) / 2);
  const y = (v) => haut + (bas - haut) * (1 - v / max);

  const groupeLignes = svg.querySelector('.evo-lines');
  const lignes = new Map([...svg.querySelectorAll('.evo-line')].map((p) => [p.dataset.numero, p]));
  const etiquettes = new Map([...svg.querySelectorAll('.evo-label')].map((t) => [t.dataset.numero, t]));
  const series = new Map([...lignes].map(([num, p]) =>
    [num, p.dataset.points.split(',').map((v) => (v === '' ? null : Number(v)))]));
  const cases = [...form.querySelectorAll('input[name="pilotes[]"]')];
  const message = form.querySelector('[data-evo-message]');
  const bulle = zone.querySelector('.evo-tooltip');
  const viseur = svg.querySelector('.evo-crosshair');
  const points = svg.querySelector('.evo-dots');

  // Choix courant : numéro → emplacement de couleur (repris du rendu serveur)
  const choix = new Map();
  lignes.forEach((p, num) => { if (p.dataset.slot) choix.set(num, Number(p.dataset.slot)); });

  // Étiquettes sans chevauchement (même règle que labels_layout() en PHP)
  function disposer(voulus, ecart) {
    const tri = [...voulus].sort((a, b) => a[1] - b[1]);
    const pos = tri.map(([, v]) => v);
    for (let i = 0; i < pos.length; i++) pos[i] = Math.max(pos[i], haut + 4, i > 0 ? pos[i - 1] + ecart : haut + 4);
    for (let i = pos.length - 1; i >= 0; i--) pos[i] = Math.min(pos[i], i < pos.length - 1 ? pos[i + 1] - ecart : bas);
    return new Map(tri.map(([k], i) => [k, pos[i]]));
  }

  function appliquer() {
    lignes.forEach((p, num) => {
      const slot = choix.get(num);
      p.classList.toggle('is-selected', !!slot);
      if (slot) p.dataset.slot = slot; else delete p.dataset.slot;
    });
    // Pilotes choisis dessinés par-dessus les lignes grises
    [...choix.keys()].forEach((num) => groupeLignes.append(lignes.get(num)));
    cases.forEach((c) => {
      const slot = choix.get(c.value);
      c.checked = !!slot;
      const pastille = c.parentElement.querySelector('.evo-swatch');
      if (slot) pastille.dataset.slot = slot; else delete pastille.dataset.slot;
    });
    const voulus = [];
    etiquettes.forEach((t, num) => {
      t.toggleAttribute('hidden', !choix.has(num));
      const s = series.get(num);
      const fin = s ? s[s.length - 1] : null;
      if (choix.has(num) && fin !== null) voulus.push([num, y(fin)]);
    });
    disposer(voulus, 14).forEach((v, num) => etiquettes.get(num).setAttribute('y', (v + 4).toFixed(1)));
    // L'adresse reflète le choix (partage, retour arrière)
    const url = new URL(window.location.href);
    url.searchParams.delete('pilotes[]');
    url.searchParams.set('pilotes', [...choix.entries()].sort((a, b) => a[1] - b[1]).map(([num]) => num).join(','));
    url.hash = 'evolution';
    history.replaceState(null, '', url);
  }

  function ajouter(num) {
    if (choix.has(num)) return true;
    if (choix.size >= MAX) return false;
    const pris = new Set(choix.values());
    let slot = 1;
    while (pris.has(slot)) slot++;
    choix.set(num, slot);
    return true;
  }

  cases.forEach((c) => c.addEventListener('change', () => {
    message.textContent = '';
    if (c.checked && !ajouter(c.value)) {
      c.checked = false;
      message.textContent = '8 pilotes au plus : décochez-en un pour en ajouter un autre.';
    } else if (!c.checked) {
      choix.delete(c.value);
    }
    appliquer();
  }));

  // « Les 5 premiers » / « Aucun » sans recharger la page
  form.querySelectorAll('[data-evo-preset]').forEach((lien) => lien.addEventListener('click', (e) => {
    e.preventDefault();
    choix.clear();
    message.textContent = '';
    cases.slice(0, Number(lien.dataset.evoPreset)).forEach((c) => ajouter(c.value));
    appliquer();
  }));
  form.querySelector('[data-evo-afficher]').hidden = true; // le choix s'applique tout seul

  // --- Survol : manche la plus proche, infobulle --------------------------------------
  let courant = null;

  function montrer(i) {
    courant = i;
    viseur.setAttribute('x1', x(i));
    viseur.setAttribute('x2', x(i));
    viseur.toggleAttribute('hidden', false);
    const lignesBulle = (choix.size ? [...choix.keys()] : [...lignes.keys()])
      .map((num) => [num, series.get(num)[i]])
      .filter(([, v]) => v !== null)
      .sort((a, b) => b[1] - a[1])
      .slice(0, choix.size ? MAX : 5);

    points.replaceChildren(...lignesBulle.filter(([num]) => choix.has(num)).map(([num, v]) => {
      const c = document.createElementNS(NS, 'circle');
      c.setAttribute('cx', x(i));
      c.setAttribute('cy', y(v));
      c.setAttribute('r', 4.5);
      c.dataset.slot = choix.get(num);
      return c;
    }));

    const titre = document.createElement('p');
    titre.className = 'evo-tooltip-titre';
    titre.textContent = 'Manche ' + manches[i] + ' · ' + noms[i] + (choix.size ? '' : ' (5 premiers)');
    const liste = document.createElement('ol');
    lignesBulle.forEach(([num, v]) => {
      const li = document.createElement('li');
      const cle = document.createElement('i');
      cle.className = 'evo-key';
      if (choix.has(num)) cle.dataset.slot = choix.get(num);
      const valeur = document.createElement('strong');
      valeur.textContent = String(v).replace('.', ',') + ' pts';
      const qui = document.createElement('span');
      qui.textContent = lignes.get(num).dataset.acronyme + ' · ' + lignes.get(num).dataset.nom;
      li.append(cle, valeur, qui);
      liste.append(li);
    });
    bulle.replaceChildren(titre, liste);
    bulle.hidden = false;
    // À droite de la ligne verticale, à gauche si la place manque
    const echelle = svg.getBoundingClientRect().width / svg.viewBox.baseVal.width;
    const px = x(i) * echelle + svg.getBoundingClientRect().left - zone.getBoundingClientRect().left + zone.scrollLeft;
    const largeur = bulle.offsetWidth;
    bulle.style.left = (px + 14 + largeur > zone.scrollLeft + zone.clientWidth ? px - 14 - largeur : px + 14) + 'px';
  }

  function cacher() {
    courant = null;
    viseur.toggleAttribute('hidden', true);
    points.replaceChildren();
    bulle.hidden = true;
  }

  svg.addEventListener('pointermove', (e) => {
    const pt = svg.createSVGPoint();
    pt.x = e.clientX;
    pt.y = e.clientY;
    const local = pt.matrixTransform(svg.getScreenCTM().inverse());
    const i = Math.round(((local.x - gauche) / (droite - gauche)) * (n - 1));
    const borne = Math.min(n - 1, Math.max(0, i));
    if (borne !== courant) montrer(borne);
  });
  svg.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') cacher(); });
  // Toucher : un appui montre la manche visée (le glissement fait défiler le graphique)
  svg.addEventListener('pointerdown', (e) => {
    if (e.pointerType === 'mouse') return;
    const pt = svg.createSVGPoint();
    pt.x = e.clientX;
    pt.y = e.clientY;
    const local = pt.matrixTransform(svg.getScreenCTM().inverse());
    montrer(Math.min(n - 1, Math.max(0, Math.round(((local.x - gauche) / (droite - gauche)) * (n - 1)))));
  });

  // Écran étroit (graphique plus large que l'écran) : on part de la fin de saison,
  // où sont les manches récentes et les acronymes
  zone.scrollLeft = zone.scrollWidth;

  zone.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
      e.preventDefault();
      const depart = courant === null ? n - 1 : courant + (e.key === 'ArrowRight' ? 1 : -1);
      montrer(Math.min(n - 1, Math.max(0, depart)));
    } else if (e.key === 'Escape') {
      cacher();
    }
  });
  zone.addEventListener('blur', cacher);
})();

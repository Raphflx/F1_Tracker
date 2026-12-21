// Graphique de l'évolution du championnat (championship.php, SVG rendu par le serveur).
// - Choix des pilotes mis en avant sans recharger : chaque pilote garde sa couleur
//   (emplacement 1 à 8) tant qu'il reste choisi ; 8 au plus ; l'adresse suit le choix.
// - Survol (ou flèches gauche / droite au clavier) : ligne verticale sur la manche la plus
//   proche et infobulle avec les points des pilotes mis en avant (les 5 premiers sinon).
// - « Tout » : toutes les lignes, toutes étiquetées ; la plus proche du pointeur (ou choisie
//   avec les flèches haut / bas) passe en avant, l'infobulle montre ses voisins au classement.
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
  const rappels = new Map([...svg.querySelectorAll('.evo-leader')].map((l) => [l.dataset.numero, l]));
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

  // Mode « Tout » : toutes les lignes à la même encre, toutes étiquetées ; le survol en met
  // une en avant (jamais 25 couleurs, cf. skill dataviz)
  let tout = svg.classList.contains('is-tout');
  const aide = form.querySelector('[data-evo-aide]');

  // Étiquettes directes sélectives (même règle que labels_select() en PHP)
  function selectionner(voulus, ecart) {
    const gardees = new Map();
    voulus.forEach(([k, v]) => {
      if ([...gardees.values()].every((autre) => Math.abs(autre - v) >= ecart)) gardees.set(k, v);
    });
    return gardees;
  }

  function appliquer() {
    svg.classList.toggle('is-tout', tout);
    aide.hidden = !tout;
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
    // Mêmes règles que le serveur : choisis → écartés (disposer) ; « Tout » → seulement là
    // où il y a la place, dans l'ordre du classement (ordre des cases), sans déplacement
    const voulus = [];
    cases.forEach((c) => {
      const s = series.get(c.value);
      const fin = s ? s[s.length - 1] : null;
      if (fin !== null && (tout || choix.has(c.value))) voulus.push([c.value, y(fin)]);
    });
    const places = tout ? selectionner(voulus, 14) : disposer(voulus, 14);
    etiquettes.forEach((t, num) => {
      t.toggleAttribute('hidden', !places.has(num));
      delete t.dataset.temporaire;
    });
    places.forEach((v, num) => etiquettes.get(num).setAttribute('y', (v + 4).toFixed(1)));
    // Trait de rappel vers l'acronyme quand il a été déplacé loin de la fin de sa ligne
    rappels.forEach((l, num) => {
      const voulu = voulus.find(([k]) => k === num);
      const place = places.get(num);
      l.setAttribute('y2', place === undefined ? l.getAttribute('y1') : place.toFixed(1));
      l.toggleAttribute('hidden', tout || !voulu || Math.abs(place - voulu[1]) <= 3);
    });
    // L'adresse reflète le choix (partage, retour arrière)
    const url = new URL(window.location.href);
    url.searchParams.delete('pilotes[]');
    url.searchParams.set('pilotes', tout ? 'tout'
      : [...choix.entries()].sort((a, b) => a[1] - b[1]).map(([num]) => num).join(','));
    url.hash = 'evolution';
    history.replaceState(null, '', url);
    cacher();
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
    if (tout) {               // cocher un pilote quitte « Tout » pour une sélection en couleur
      tout = false;
      choix.clear();
    }
    if (c.checked && !ajouter(c.value)) {
      c.checked = false;
      message.textContent = '8 pilotes au plus : décochez-en un pour en ajouter un autre.';
    } else if (!c.checked) {
      choix.delete(c.value);
    }
    appliquer();
  }));

  // « Les 5 premiers » / « Tout » / « Aucun » sans recharger la page
  form.querySelectorAll('[data-evo-preset]').forEach((lien) => lien.addEventListener('click', (e) => {
    e.preventDefault();
    choix.clear();
    message.textContent = '';
    tout = lien.dataset.evoPreset === 'tout';
    if (!tout) cases.slice(0, Number(lien.dataset.evoPreset)).forEach((c) => ajouter(c.value));
    appliquer();
  }));
  form.querySelector('[data-evo-afficher]').hidden = true; // le choix s'applique tout seul

  // --- Survol : manche la plus proche, infobulle --------------------------------------
  let courant = null;
  let cible = null;      // mode « Tout » : pilote mis en avant (le plus proche du pointeur)

  // Pilotes présents à la manche i, du premier au dernier
  const classementManche = (i) => [...lignes.keys()]
    .map((num) => [num, series.get(num)[i]])
    .filter(([, v]) => v !== null)
    .sort((a, b) => b[1] - a[1]);

  function cle(num) {
    const i = document.createElement('i');
    i.className = 'evo-key';
    if (choix.has(num)) i.dataset.slot = choix.get(num);
    return i;
  }

  function ligneBulle(num, v, rang) {
    const li = document.createElement('li');
    const valeur = document.createElement('strong');
    valeur.textContent = String(v).replace('.', ',') + ' pts';
    const qui = document.createElement('span');
    qui.textContent = (rang ? rang + '. ' : '') + lignes.get(num).dataset.acronyme + ' · ' + lignes.get(num).dataset.nom;
    li.append(cle(num), valeur, qui);
    return li;
  }

  function point(i, v, slot) {
    const c = document.createElementNS(NS, 'circle');
    c.setAttribute('cx', x(i));
    c.setAttribute('cy', y(v));
    c.setAttribute('r', 4.5);
    if (slot) c.dataset.slot = slot; else c.classList.add('is-cible');
    return c;
  }

  function mettreEnAvant(num) {
    cible = num;
    svg.classList.toggle('has-hover', num !== null);
    lignes.forEach((l, k) => l.classList.toggle('is-hover', k === num));
    etiquettes.forEach((t, k) => {
      t.classList.toggle('is-hover', k === num);
      // Acronyme masqué faute de place : montré le temps du survol, au bout de sa ligne
      if (t.dataset.temporaire && k !== num) {
        t.toggleAttribute('hidden', true);
        delete t.dataset.temporaire;
      }
      if (k === num && t.hasAttribute('hidden')) {
        const s = series.get(num);
        t.setAttribute('y', (y(s[s.length - 1]) + 4).toFixed(1));
        t.toggleAttribute('hidden', false);
        t.dataset.temporaire = '1';
      }
    });
    if (num !== null) groupeLignes.append(lignes.get(num));
  }

  // i : manche ; yVise : hauteur du pointeur (mode « Tout » : ligne la plus proche)
  function montrer(i, yVise) {
    courant = i;
    viseur.setAttribute('x1', x(i));
    viseur.setAttribute('x2', x(i));
    viseur.toggleAttribute('hidden', false);
    const classement = classementManche(i);
    const titre = document.createElement('p');
    titre.className = 'evo-tooltip-titre';
    const liste = document.createElement('ol');

    if (tout) {
      if (yVise !== undefined && classement.length) {
        mettreEnAvant(classement.reduce((m, c) => (Math.abs(y(c[1]) - yVise) < Math.abs(y(m[1]) - yVise) ? c : m))[0]);
      } else if (cible === null || !classement.some(([num]) => num === cible)) {
        mettreEnAvant(classement.length ? classement[0][0] : null);
      }
      const k = classement.findIndex(([num]) => num === cible);
      titre.textContent = 'Manche ' + manches[i] + ' · ' + noms[i];
      // Le pilote visé et ses voisins au classement de la manche
      classement.slice(Math.max(0, k - 3), k + 4).forEach(([num, v]) => {
        const li = ligneBulle(num, v, classement.findIndex(([n2]) => n2 === num) + 1);
        if (num === cible) li.classList.add('is-cible');
        liste.append(li);
      });
      points.replaceChildren(...(k >= 0 ? [point(i, classement[k][1], null)] : []));
    } else {
      const lignesBulle = (choix.size ? classement.filter(([num]) => choix.has(num)) : classement.slice(0, 5));
      titre.textContent = 'Manche ' + manches[i] + ' · ' + noms[i] + (choix.size ? '' : ' (5 premiers)');
      lignesBulle.forEach(([num, v]) => liste.append(ligneBulle(num, v)));
      points.replaceChildren(...lignesBulle.filter(([num]) => choix.has(num)).map(([num, v]) => point(i, v, choix.get(num))));
    }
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
    mettreEnAvant(null);
    viseur.toggleAttribute('hidden', true);
    points.replaceChildren();
    bulle.hidden = true;
  }

  // Position du pointeur dans le repère du SVG → [manche, hauteur]
  function viser(e) {
    const pt = svg.createSVGPoint();
    pt.x = e.clientX;
    pt.y = e.clientY;
    const local = pt.matrixTransform(svg.getScreenCTM().inverse());
    return [Math.min(n - 1, Math.max(0, Math.round(((local.x - gauche) / (droite - gauche)) * (n - 1)))), local.y];
  }

  svg.addEventListener('pointermove', (e) => {
    const [i, yVise] = viser(e);
    if (i !== courant || tout) montrer(i, yVise);
  });
  svg.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') cacher(); });
  // Toucher : un appui montre la manche visée (le glissement fait défiler le graphique)
  svg.addEventListener('pointerdown', (e) => {
    if (e.pointerType === 'mouse') return;
    montrer(...viser(e));
  });

  // Écran étroit (graphique plus large que l'écran) : on part de la fin de saison,
  // où sont les manches récentes et les acronymes
  zone.scrollLeft = zone.scrollWidth;

  zone.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
      e.preventDefault();
      const depart = courant === null ? n - 1 : courant + (e.key === 'ArrowRight' ? 1 : -1);
      montrer(Math.min(n - 1, Math.max(0, depart)));
    } else if (tout && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
      // Mode « Tout » : pilote suivant (↓) ou précédent (↑) au classement de la manche
      e.preventDefault();
      const i = courant === null ? n - 1 : courant;
      const classement = classementManche(i);
      const k = classement.findIndex(([num]) => num === cible);
      const suivant = classement[Math.min(classement.length - 1, Math.max(0, k + (e.key === 'ArrowDown' ? 1 : -1)))];
      if (suivant) mettreEnAvant(suivant[0]);
      montrer(i);
    } else if (e.key === 'Escape') {
      cacher();
    }
  });
  zone.addEventListener('blur', cacher);
})();

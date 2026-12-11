// Compte à rebours du live timing : phase de la session + temps restant, chaque seconde.
// Lit les bornes de la session dans les attributs data-* de #livetiming-countdown.
(function () {
  const el = document.getElementById('livetiming-countdown');
  if (!el) return;

  const phaseEl = el.querySelector('[data-countdown-phase]');
  const labelEl = el.querySelector('[data-countdown-label]');
  const valueEl = el.querySelector('[data-countdown-value]');
  const phaseTextEl = el.querySelector('[data-countdown-phase-text]');
  if (!phaseEl || !labelEl || !valueEl || !phaseTextEl) return;

  const startTs = parseInt(el.dataset.start, 10) * 1000;
  const endTs   = parseInt(el.dataset.end, 10) * 1000;

  const pad = (n) => String(n).padStart(2, '0');

  // Découpe une durée en unités affichables : [[valeur, unité], …]
  function units(ms) {
    const total   = Math.max(0, Math.floor(ms / 1000));
    const days    = Math.floor(total / 86400);
    const hours   = Math.floor((total % 86400) / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const seconds = total % 60;

    if (days > 0)  return [[days, 'j'], [pad(hours), 'h'], [pad(minutes), 'min']];
    if (hours > 0) return [[hours, 'h'], [pad(minutes), 'min'], [pad(seconds), 's']];
    return [[minutes, 'min'], [pad(seconds), 's']];
  }

  // Construit le chiffre en nœuds DOM (pas d'innerHTML)
  function renderUnits(parts) {
    const frag = document.createDocumentFragment();
    parts.forEach(([value, unit]) => {
      const group = document.createElement('span');
      group.textContent = value;
      const u = document.createElement('span');
      u.className = 'unit';
      u.textContent = unit;
      group.appendChild(u);
      frag.appendChild(group);
    });
    valueEl.classList.remove('countdown-value--text');
    valueEl.replaceChildren(frag);
  }

  function renderText(text) {
    valueEl.classList.add('countdown-value--text');
    valueEl.textContent = text;
  }

  function setPhase(phase, phaseText, label) {
    el.dataset.phase = phase;
    phaseEl.dataset.phase = phase;
    phaseTextEl.textContent = phaseText;
    labelEl.textContent = label;
  }

  // Premier calcul fait : on retire les emplacements gris (squelettes)
  function finChargement() {
    [labelEl, valueEl].forEach((n) => n.classList.remove('skeleton', 'skeleton--line'));
    valueEl.removeAttribute('aria-busy');
  }

  function tick() {
    finChargement();
    if (!startTs || !endTs) {
      setPhase('finished', 'Aucune session', '');
      renderText('Horaires indisponibles');
      return false;
    }

    const now = Date.now();
    if (now < startTs) {
      setPhase('upcoming', 'À venir', 'Début de la session dans');
      renderUnits(units(startTs - now));
    } else if (now <= endTs) {
      setPhase('live', 'En direct', 'Fin de la session dans');
      renderUnits(units(endTs - now));
    } else {
      setPhase('finished', 'Terminée', '');
      renderText('Session terminée');
      return false;
    }
    return true;
  }

  if (tick()) {
    const timer = setInterval(() => { if (!tick()) clearInterval(timer); }, 1000);
  }
})();

// Couleurs d'écuries lisibles dans le thème actif.
// Chaque élément [data-team-colour="#rrggbb"] reçoit la variable CSS --team, ajustée
// (éclaircie en sombre, assombrie en clair) jusqu'à 3:1 de contraste sur son fond.
// Utilisé par les résultats d'un GP (grandprix.php) et le classement de démo (classement.js).
(function () {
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
  // Fond réel : premier ancêtre au fond opaque
  function fond(el) {
    for (let n = el; n; n = n.parentElement) {
      const m = getComputedStyle(n).backgroundColor.match(/[\d.]+/g);
      if (m && (m.length < 4 || Number(m[3]) > 0.5)) return m.slice(0, 3).map(Number);
    }
    return [255, 255, 255];
  }
  function lisible(hex, surface) {
    if (!/^#[0-9a-f]{6}$/i.test(hex || '')) return null;
    const sombre = luminance(surface) < 0.2;
    let c = rgb(hex);
    for (let i = 0; i < 20 && contraste(c, surface) < 3; i++) {
      c = c.map((v) => Math.round(sombre ? v + (255 - v) * 0.12 : v * 0.88));
    }
    return 'rgb(' + c.join(',') + ')';
  }

  // Applique les couleurs dans « racine » (document par défaut)
  function appliquer(racine) {
    const elements = (racine || document).querySelectorAll('[data-team-colour]');
    if (!elements.length) return;
    const surface = fond(elements[0].parentElement || elements[0]);
    elements.forEach((el) => {
      const c = lisible(el.dataset.teamColour, surface);
      if (c) el.style.setProperty('--team', c); // CSSOM : autorisé par la CSP
      else el.style.removeProperty('--team');
    });
  }

  window.f1CouleursEcuries = appliquer;

  document.addEventListener('DOMContentLoaded', () => appliquer());
  // Changement de thème (bouton ou système) : on recalcule
  new MutationObserver(() => appliquer()).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => appliquer());
})();

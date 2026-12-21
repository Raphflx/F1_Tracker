// Thème clair / sombre.
// Chargé de façon synchrone dans le <head> (includes/header.php) : le thème mémorisé
// est appliqué avant le premier affichage, sans flash. Un script en ligne serait
// bloqué par la CSP (script-src 'self').
// Sans choix mémorisé, le site suit prefers-color-scheme (géré en CSS).
(function () {
  const CLE = 'f1-theme';
  const racine = document.documentElement;
  const systeme = window.matchMedia('(prefers-color-scheme: dark)');

  function lireChoix() {
    try {
      const v = localStorage.getItem(CLE);
      return v === 'light' || v === 'dark' ? v : null;
    } catch (_) {
      return null; // stockage indisponible (navigation privée stricte…)
    }
  }

  function memoriser(theme) {
    try {
      // Choisir le thème du système revient à le suivre de nouveau
      if (theme === (systeme.matches ? 'dark' : 'light')) localStorage.removeItem(CLE);
      else localStorage.setItem(CLE, theme);
    } catch (_) {
      // Le choix vaut alors pour la page en cours seulement
    }
  }

  function themeActif() {
    return racine.dataset.theme || (systeme.matches ? 'dark' : 'light');
  }

  // Couleur de la barre du navigateur mobile (<meta name="theme-color">, une par thème
  // du système dans header.php) : un thème forcé impose sa couleur aux deux balises.
  // Les valeurs viennent des balises elles-mêmes : aucune couleur codée ici.
  function majCouleurBarre() {
    const metas = [...document.querySelectorAll('meta[name="theme-color"][media]')];
    metas.forEach((m) => { if (!m.dataset.couleur) m.dataset.couleur = m.content; });
    const force = racine.dataset.theme;
    const modele = force && metas.find((m) => m.media.includes(force));
    metas.forEach((m) => { m.content = modele ? modele.dataset.couleur : m.dataset.couleur; });
  }

  // 1) Avant l'affichage : appliquer le choix mémorisé (les balises theme-color
  //    précèdent ce script dans le <head>)
  const choix = lireChoix();
  if (choix) racine.dataset.theme = choix;
  majCouleurBarre();

  // 2) Une fois le DOM prêt : brancher le bouton de bascule
  function majBouton(bouton) {
    const sombre = themeActif() === 'dark';
    // Libellé fixe + aria-pressed : « Thème sombre, activé / désactivé »
    bouton.setAttribute('aria-pressed', sombre ? 'true' : 'false');
  }

  document.addEventListener('DOMContentLoaded', function () {
    const bouton = document.querySelector('[data-theme-toggle]');
    if (!bouton) return;

    bouton.hidden = false; // inutile sans JS : le bouton reste masqué
    majBouton(bouton);

    bouton.addEventListener('click', function () {
      const nouveau = themeActif() === 'dark' ? 'light' : 'dark';
      memoriser(nouveau);
      if (lireChoix() === null && nouveau === (systeme.matches ? 'dark' : 'light')) {
        delete racine.dataset.theme; // retour au thème du système
      } else {
        racine.dataset.theme = nouveau;
      }
      majCouleurBarre();
      majBouton(bouton);
    });

    // Le système change de thème : on suit, sauf choix mémorisé
    systeme.addEventListener('change', function () {
      if (!lireChoix()) {
        delete racine.dataset.theme;
        majCouleurBarre();
        majBouton(bouton);
      }
    });
  });
})();

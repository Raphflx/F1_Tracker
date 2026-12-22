// Détail d'un pilote dans le tableau d'une course (grandprix.php) : le bouton en fin de
// ligne affiche la ligne suivante (écurie, grille, tours, trains de pneus). Sans JavaScript,
// les boutons restent masqués : l'essentiel est déjà dans la ligne et le ruban.
(function () {
  document.querySelectorAll('[data-detail]').forEach((bouton) => {
    const detail = document.getElementById(bouton.getAttribute('aria-controls'));
    if (!detail) return;
    bouton.hidden = false;
    bouton.addEventListener('click', () => {
      detail.hidden = !detail.hidden;
      bouton.setAttribute('aria-expanded', String(!detail.hidden));
    });
  });
})();

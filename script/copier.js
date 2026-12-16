// Bouton « Copier l'adresse » (adresse d'abonnement à l'agenda, calendar.php).
// <button data-copier="id-du-champ"> copie la valeur du champ ; le libellé du bouton
// confirme pendant 2 s et [data-copier-etat] (role="status") l'annonce aux lecteurs d'écran.
// Presse-papiers indisponible (page non sécurisée, refus) : l'adresse est sélectionnée.
(function () {
  const etat = document.querySelector('[data-copier-etat]');
  const annoncer = (texte) => { if (etat) etat.textContent = texte; };

  document.querySelectorAll('[data-copier]').forEach((bouton) => {
    const champ = document.getElementById(bouton.dataset.copier);
    if (!champ) return;
    const libelle = bouton.textContent;
    let minuteur = null;

    // Un clic dans le champ sélectionne toute l'adresse (copie manuelle facilitée)
    champ.addEventListener('focus', () => champ.select());

    bouton.hidden = false;
    bouton.addEventListener('click', async () => {
      try {
        if (!navigator.clipboard || !window.isSecureContext) throw new Error('indisponible');
        await navigator.clipboard.writeText(champ.value);
        bouton.textContent = 'Adresse copiée';
        annoncer('Adresse copiée dans le presse-papiers.');
        clearTimeout(minuteur);
        minuteur = setTimeout(() => { bouton.textContent = libelle; }, 2000);
      } catch (_) {
        champ.focus();
        champ.select();
        annoncer('Copie automatique impossible : l’adresse est sélectionnée, copiez-la avec Ctrl+C (ou Cmd+C).');
      }
    });
  });
})();

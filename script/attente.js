// Page d'attente (includes/attente.php) : demande la page complète, puis l'affiche à la place.
// L'adresse ne change pas, et le retour arrière comme le rechargement rendent la même page.
// document.write() est voulu : il exécute les scripts de la page reçue, comme une navigation.
(function () {
  const zone = document.querySelector('[data-attente]');
  if (!zone) return;

  function echec() {
    zone.querySelector('[data-attente-etat]').textContent = 'Le chargement a échoué.';
    zone.querySelector('[data-attente-lignes]').hidden = true;
    zone.querySelector('[data-attente-erreur]').hidden = false;
  }

  fetch(location.href, {
    headers: { 'X-F1-Complet': '1' },
    cache: 'no-store',
    signal: AbortSignal.timeout ? AbortSignal.timeout(30000) : undefined,
  })
    .then((reponse) => reponse.text().then((html) => {
      if (!html.includes('</html>')) throw new Error('Page incomplète');
      const ancre = location.hash.slice(1);
      document.open();
      document.write(html);
      document.close();
      // Une ancre (championship.php#evolution) n'est pas suivie toute seule
      const cible = ancre ? document.getElementById(decodeURIComponent(ancre)) : null;
      if (cible) cible.scrollIntoView();
    }))
    .catch(echec);
})();

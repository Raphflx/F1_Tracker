<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Page d'attente (cache vide)
|--------------------------------------------------------------------------
| Envoyée tout de suite par cache_signaler_absence() (lib/cache.php) quand une page
| doit interroger OpenF1 sans copie en cache. script/attente.js demande alors la même
| adresse avec l'en-tête X-F1-Complet, puis affiche la réponse à la place.
| Sans JavaScript : la page se recharge avec ?complet=1.
| Variables : $pageTitle, $titreAttente, $navSection (facultative).
*/

$adresse = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$complete = $adresse . '?' . http_build_query(array_merge($_GET, ['complet' => 1]));
require __DIR__ . '/header.php';
?>

<div data-attente>
  <h1 class="display"><?= htmlspecialchars($titreAttente, ENT_QUOTES) ?></h1>
  <p class="attente-etat" role="status" data-attente-etat>Chargement des données depuis OpenF1…</p>
  <div data-attente-erreur hidden>
    <?= retry_notice_html('La page n’a pas pu être chargée.', $_SERVER['REQUEST_URI'] ?? $adresse, 'none') ?>
  </div>
  <div class="attente-lignes" aria-hidden="true" data-attente-lignes>
    <?php for ($i = 0; $i < 10; $i++): ?><span class="skeleton"></span><?php endfor; ?>
  </div>
  <noscript>
    <meta http-equiv="refresh" content="0;url=<?= htmlspecialchars($complete, ENT_QUOTES) ?>">
    <p><a href="<?= htmlspecialchars($complete, ENT_QUOTES) ?>">Afficher la page</a></p>
  </noscript>
</div>
<script src="<?= asset('script/attente.js') ?>"></script>

<?php require __DIR__ . '/footer.php';

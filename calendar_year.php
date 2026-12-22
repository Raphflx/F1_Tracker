<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Choix de la saison – Calendrier
|--------------------------------------------------------------------------
| - Récupère automatiquement les années disponibles via OpenF1
| - Affiche les saisons triées (récentes d'abord)
| - Mène vers calendar.php?year=XXXX
*/

require_once __DIR__ . '/lib/openf1.php';

$pageTitle = 'Choisir une saison – F1 Tracker';

$errorMessage = null;
$years = [];

page_attente('Saisons'); // cache vide : la page s'affiche avant ses données
try {
    $years = f1_get_years();

    // Si l'API renvoie vide, on garde au moins la saison en cours
    if (empty($years)) {
        $errorMessage = 'Aucune saison trouvée sur OpenF1. Seule la saison en cours est proposée.';
        $years = [(int)date('Y')];
    }
} catch (Throwable $e) {
    error_log('[F1Tracker] calendar_year.php : ' . $e->getMessage());
    $errorMessage = 'La liste des saisons n’a pas pu être chargée depuis OpenF1. Seule la saison en cours est proposée.';
    $years = [(int)date('Y')];
}

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';
$currentYear = (int)date('Y');
?>

<header class="gp-head">
  <h1 class="display">Saisons</h1>
  <p class="gp-lieu">Choisissez une saison pour voir ses Grands Prix.</p>
</header>

<?php if ($errorMessage): ?>
  <?= retry_notice_html($errorMessage, 'calendar_year.php', 'status') ?>
<?php endif; ?>

<ul class="year-list">
  <?php foreach ($years as $year): ?>
    <?php $isCurrent = (int)$year === $currentYear; ?>
    <li>
      <a href="calendar.php?year=<?= (int)$year ?>"<?= $isCurrent ? ' class="is-current"' : '' ?>>
        <span class="year"><?= (int)$year ?></span>
        <span class="meta"><?= $isCurrent ? 'Cette année' : ((int)$year > $currentYear ? 'À venir' : 'Terminée') ?></span>
        <?= icon('chevron-right') ?>
      </a>
    </li>
  <?php endforeach; ?>
</ul>

<?php
require __DIR__ . '/includes/footer.php';

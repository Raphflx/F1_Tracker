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

try {
    $years = f1_get_years();

    // Si l'API renvoie vide, on garde au moins la saison en cours
    if (empty($years)) {
        $errorMessage = 'Aucune saison trouvée sur OpenF1. Seule la saison en cours est proposée.';
        $years = [(int)date('Y')];
    }
} catch (Throwable $e) {
    error_log('[F1Tracker] calendar_year.php : ' . $e->getMessage());
    $errorMessage = 'La liste des saisons n’a pas pu être chargée depuis OpenF1. Seule la saison en cours est proposée, réessayez dans quelques minutes pour les autres.';
    $years = [(int)date('Y')];
}

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';
$currentYear = (int)date('Y');
?>

<header class="page-head">
  <h1 class="display display--l">Calendrier</h1>
  <p class="lead">Choisissez une saison pour voir ses Grands Prix et les horaires de chaque week-end.</p>
</header>

<?php if ($errorMessage): ?>
  <p class="notice" role="status"><?= htmlspecialchars($errorMessage, ENT_QUOTES) ?></p>
<?php endif; ?>

<ul class="year-grid">
  <?php foreach ($years as $year): ?>
    <?php $isCurrent = (int)$year === $currentYear; ?>
    <li>
      <a href="calendar.php?year=<?= (int)$year ?>"<?= $isCurrent ? ' class="is-current"' : '' ?>>
        <span class="year"><?= (int)$year ?></span>
        <span class="meta"><?= $isCurrent ? 'Saison en cours' : ((int)$year > $currentYear ? 'À venir' : 'Saison terminée') ?></span>
      </a>
    </li>
  <?php endforeach; ?>
</ul>

<?php
require __DIR__ . '/includes/footer.php';

<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Pilotes et écuries (drivers.php)
|--------------------------------------------------------------------------
| - Tous les pilotes d'une saison (?year=), regroupés par écurie dans l'ordre
|   du championnat des constructeurs ; chaque pilote mène à sa fiche (driver.php),
|   chaque écurie à la sienne (team.php)
| - Données : f1_get_drivers_list() (championnat, même cache : aucun appel en plus)
*/

require_once __DIR__ . '/lib/openf1.php';

// Saison (défaut : année en cours ; en début d'année sans course, la précédente)
$year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2023, 'max_range' => 2100]]);
$yearChoisi = is_int($year);
$year = $yearChoisi ? $year : (int)date('Y');

$errorMessage = null;
$liste = null;
$years = [];

try {
    $liste = f1_get_drivers_list($year);
    if (!$yearChoisi && !$liste['teams']) {
        $year--;
        $liste = f1_get_drivers_list($year);
    }
    // Données OpenF1 disponibles depuis 2023
    $years = array_values(array_filter(f1_get_years(), static fn($y) => $y >= 2023));
} catch (Throwable $e) {
    error_log('[F1Tracker] drivers.php : ' . $e->getMessage());
    $errorMessage = 'La liste des pilotes n’a pas pu être chargée depuis OpenF1. Réessayez dans quelques minutes.';
}

$pageTitle = 'Pilotes et écuries ' . $year . ' – F1 Tracker';
$pageDescription = 'Tous les pilotes et toutes les écuries de la saison ' . $year . ' de Formule 1, avec leur place au championnat et leur fiche.';

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';

$ecuries = $liste['teams'] ?? [];
$nbPilotes = array_sum(array_map(static fn($e) => count($e['drivers']), $ecuries));
$rang = static fn(?int $p): string => $p === null ? '' : $p . ($p === 1 ? 'er' : 'e');
// « 0 pt », « 1 pt », « 0,5 pt », « 18 pts » (espace insécable)
$pts = static fn(?float $v): string => (format_points($v) ?: '0') . "\u{00A0}" . ((float)$v <= 1 ? 'pt' : 'pts');
?>

<header class="page-head">
  <h1 class="display display--l">Pilotes et écuries <?= (int)$year ?></h1>
  <?php if ($ecuries): ?>
    <p class="lead">
      <?= $nbPilotes ?> pilotes, <?= count($ecuries) ?> écuries<?php if (!empty($liste['meeting'])): ?>.
        Places au championnat <?= $liste['complete'] ? 'finales' : 'après la manche ' . (int)$liste['meeting']['round'] ?><?php endif; ?>.
      Choisissez un pilote ou une écurie pour voir sa saison.
    </p>
  <?php endif; ?>
</header>

<?php if ($years && !$errorMessage): ?>
  <!-- Choix de la saison (formulaire GET, sans JS) -->
  <form class="session-picker drivers-picker" method="get" action="drivers.php">
    <label>
      Saison
      <select name="year">
        <?php foreach ($years as $y): ?>
          <option value="<?= (int)$y ?>"<?= (int)$y === $year ? ' selected' : '' ?>><?= (int)$y ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button type="submit" class="btn btn--secondary">Afficher</button>
  </form>
<?php endif; ?>

<?php if ($errorMessage): ?>
  <p class="notice" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES) ?></p>
<?php elseif (!$ecuries): ?>
  <div class="empty-state">
    <p>Aucun pilote connu pour la saison <?= (int)$year ?> pour le moment.</p>
  </div>
<?php else: ?>
  <div class="drivers-grid">
    <?php foreach ($ecuries as $i => $e): ?>
      <section class="team-card" aria-labelledby="ecurie-<?= $i ?>"<?= $e['team_colour'] ? ' data-team-colour="' . htmlspecialchars($e['team_colour'], ENT_QUOTES) . '"' : '' ?>>
        <header class="team-card-head">
          <span class="st-team-bar" aria-hidden="true"></span>
          <h2 id="ecurie-<?= $i ?>" class="team-card-name">
            <a class="team-card-link" href="team.php?year=<?= (int)$year ?>&amp;nom=<?= htmlspecialchars(rawurlencode($e['team']), ENT_QUOTES) ?>"><?= htmlspecialchars($e['team'], ENT_QUOTES) ?></a>
          </h2>
          <?php if ($e['position'] !== null): ?>
            <p class="team-card-rank meta"><?= $rang($e['position']) ?> · <?= htmlspecialchars($pts($e['points']), ENT_QUOTES) ?></p>
          <?php endif; ?>
        </header>
        <ul class="driver-cards">
          <?php foreach ($e['drivers'] as $p): ?>
            <li>
              <a class="driver-card" href="driver.php?year=<?= (int)$year ?>&amp;number=<?= (int)$p['key'] ?>"<?= !empty($p['team_colour']) ? ' data-team-colour="' . htmlspecialchars($p['team_colour'], ENT_QUOTES) . '"' : '' ?>>
                <span class="driver-card-number" aria-hidden="true"><?= (int)$p['key'] ?></span>
                <span class="driver-card-body">
                  <span class="driver-card-name"><?= htmlspecialchars($p['name'], ENT_QUOTES) ?></span>
                  <span class="driver-card-meta">
                    N° <?= (int)$p['key'] ?><?php if (($p['position'] ?? null) !== null): ?>, <?= $rang((int)$p['position']) ?> au championnat, <?= htmlspecialchars($pts($p['points']), ENT_QUOTES) ?><?php endif; ?>
                  </span>
                </span>
                <?= icon('chevron-right') ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endforeach; ?>
  </div>
  <script src="<?= asset('script/team-colours.js') ?>"></script>
<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';

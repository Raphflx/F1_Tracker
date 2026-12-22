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

page_attente($yearChoisi ? 'Pilotes et écuries ' . $year : 'Pilotes et écuries'); // cache vide : la page s'affiche avant ses données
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
    $errorMessage = 'La liste des pilotes n’a pas pu être chargée depuis OpenF1.';
}

$pageTitle = 'Pilotes et écuries ' . $year . ' – F1 Tracker';
$pageDescription = 'Tous les pilotes et toutes les écuries de la saison ' . $year . ' de Formule 1, avec leur place au championnat et leur fiche.';

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';

$ecuries = $liste['teams'] ?? [];
$nbPilotes = array_sum(array_map(static fn($e) => count($e['drivers']), $ecuries));
$rang = static fn(?int $p): string => $p === null ? '' : $p . ($p === 1 ? 'er' : 'e');
?>

<header class="gp-head">
  <h1 class="display">Pilotes et écuries <?= (int)$year ?></h1>
  <?php if ($ecuries): ?>
    <p class="gp-lieu"><?= $nbPilotes ?> pilotes, <?= count($ecuries) ?> écuries<?php if (!empty($liste['meeting'])): ?>, places au championnat <?= $liste['complete'] ? 'finales' : 'après la manche ' . (int)$liste['meeting']['round'] ?><?php endif; ?></p>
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
  <?= retry_notice_html($errorMessage, 'drivers.php?year=' . (int)$year) ?>
<?php elseif (!$ecuries): ?>
  <div class="empty-state">
    <p>Aucun pilote connu pour la saison <?= (int)$year ?> pour le moment.</p>
  </div>
<?php else: ?>
  <?php $classes = (bool)array_filter($ecuries, static fn($e) => $e['position'] !== null); ?>
  <!-- Un groupe de lignes par écurie, dans l'ordre du championnat des constructeurs -->
  <table class="res-table pilotes-table">
    <caption class="visually-hidden">Pilotes de la saison <?= (int)$year ?>, par écurie</caption>
    <thead>
      <tr>
        <th scope="col" class="c-numero"><abbr title="Numéro">N°</abbr></th>
        <th scope="col">Pilote</th>
        <?php if ($classes): ?>
          <th scope="col" class="c-num">Place</th>
          <th scope="col" class="c-num c-pts">Points</th>
        <?php endif; ?>
      </tr>
    </thead>
    <?php foreach ($ecuries as $e): ?>
      <tbody<?= $e['team_colour'] ? ' data-team-colour="' . htmlspecialchars($e['team_colour'], ENT_QUOTES) . '"' : '' ?>>
        <tr class="ligne-ecurie">
          <th scope="rowgroup" colspan="2"><a class="team-link" href="team.php?year=<?= (int)$year ?>&amp;nom=<?= htmlspecialchars(rawurlencode($e['team']), ENT_QUOTES) ?>"><?= htmlspecialchars($e['team'], ENT_QUOTES) ?></a></th>
          <?php if ($classes): ?>
            <td class="c-num"><?= $e['position'] !== null ? $rang($e['position']) : '' ?></td>
            <td class="c-num c-pts"><?= $e['position'] !== null ? htmlspecialchars(format_points($e['points']) ?: '0', ENT_QUOTES) : '' ?></td>
          <?php endif; ?>
        </tr>
        <?php foreach ($e['drivers'] as $p): ?>
          <tr>
            <td class="c-numero"><?= (int)$p['key'] ?></td>
            <th scope="row"><?= driver_name_html($p, 'driver.php?year=' . (int)$year . '&number=' . (int)$p['key']) ?></th>
            <?php if ($classes): ?>
              <td class="c-num"><?= ($p['position'] ?? null) !== null ? $rang((int)$p['position']) : absent_html() ?></td>
              <td class="c-num c-pts"><?= ($p['points'] ?? null) !== null ? htmlspecialchars(format_points($p['points']) ?: '0', ENT_QUOTES) : absent_html() ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    <?php endforeach; ?>
  </table>
  <script src="<?= asset('script/team-colours.js') ?>"></script>
<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';

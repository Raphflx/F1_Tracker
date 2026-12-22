<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Fiche pilote (driver.php?year=&number=)
|--------------------------------------------------------------------------
| - Bilan de la saison d'un pilote : place au championnat, victoires, podiums,
|   poles, abandons
| - Résultats Grand Prix par Grand Prix (qualification, sprint, course, points)
| - Accessible depuis le championnat et les résultats d'un Grand Prix
*/

require_once __DIR__ . '/lib/openf1.php';

$year   = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2023, 'max_range' => 2100]]);
$number = filter_input(INPUT_GET, 'number', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);
$year   = is_int($year) ? $year : (int)date('Y');

$errorMessage = null;
$fiche = null;

if (!is_int($number)) {
    http_response_code(400);
} else {
    page_attente('Fiche pilote', 'drivers.php'); // cache vide : la page s'affiche avant ses données
    try {
        $fiche = f1_get_driver_season($year, $number);
        if ($fiche === null) {
            http_response_code(404);
        }
    } catch (Throwable $e) {
        error_log('[F1Tracker] driver.php : ' . $e->getMessage());
        $errorMessage = 'La fiche du pilote n’a pas pu être chargée depuis OpenF1.';
    }
}

$navSection = 'drivers.php';
$pageTitle = ($fiche ? $fiche['driver']['name'] . ' – Saison ' . $year : 'Pilote') . ' – F1 Tracker';
if ($fiche) {
    $pageDescription = 'Saison ' . $year . ' de ' . $fiche['driver']['name'] . ' : résultats Grand Prix par Grand Prix, victoires, podiums et place au championnat.';
}

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';

/** Position d'une session : « 1 », « Abandon », « Non classé »… ou vide s'il n'y a pas participé. */
$position = static fn(?array $r): string => match (true) {
    $r === null => '',
    $r['status'] === 'dnf' && $r['position'] !== null => $r['position'] . ', abandon', // abandon classé
    default => format_result_status($r) ?? (string)$r['position'],
};
$rang = static fn(int $p): string => $p . ($p === 1 ? 'er' : 'e');
?>

<a class="back-link" href="drivers.php?year=<?= (int)$year ?>"><?= icon('chevron-left') ?>Pilotes <?= (int)$year ?></a>

<?php if ($errorMessage): ?>
  <?= retry_notice_html($errorMessage, 'driver.php?year=' . (int)$year . '&number=' . (int)$number) ?>
<?php elseif (!$fiche): ?>
  <div class="empty-state">
    <p>Aucun résultat pour ce pilote en <?= (int)$year ?>. Choisissez un pilote dans la <a href="drivers.php?year=<?= (int)$year ?>">liste des pilotes <?= (int)$year ?></a>.</p>
  </div>
<?php else: ?>
  <?php $p = $fiche['driver']; $st = $fiche['stats']; ?>

  <header class="driver-head"<?= $p['team_colour'] ? ' data-team-colour="' . htmlspecialchars($p['team_colour'], ENT_QUOTES) . '"' : '' ?>>
    <p class="driver-number" aria-hidden="true"><?= (int)$p['number'] ?></p>
    <div>
      <h1 class="display"><?= htmlspecialchars($p['name'], ENT_QUOTES) ?></h1>
      <p class="gp-lieu">
        <?php if ($p['team'] !== ''): ?>
          <a class="team-link" href="team.php?year=<?= (int)$year ?>&amp;nom=<?= htmlspecialchars(rawurlencode($p['team']), ENT_QUOTES) ?>"><?= htmlspecialchars($p['team'], ENT_QUOTES) ?></a>
        <?php else: ?>Écurie inconnue<?php endif; ?>
        <span><span class="visually-hidden">N° <?= (int)$p['number'] ?>, </span>saison <?= (int)$year ?></span>
      </p>
    </div>
  </header>

  <!-- Bilan de la saison -->
  <dl class="bilan">
    <div>
      <dt>Championnat</dt>
      <dd><?= $fiche['standing'] && $fiche['standing']['position'] ? $rang((int)$fiche['standing']['position']) . ', ' . htmlspecialchars(format_points($fiche['standing']['points']) ?: '0', ENT_QUOTES) . ' points' : 'Non publié' ?></dd>
    </div>
    <?php foreach (['races' => 'Courses', 'wins' => 'Victoires', 'podiums' => 'Podiums', 'poles' => 'Pole positions', 'dnfs' => 'Abandons'] as $cle => $libelle): ?>
      <div><dt><?= $libelle ?></dt><dd><?= (int)$st[$cle] ?></dd></div>
    <?php endforeach; ?>
    <?php if ($st['best'] && $st['best'] > 1): ?>
      <div><dt>Meilleure course</dt><dd><?= $rang((int)$st['best']) ?></dd></div>
    <?php endif; ?>
  </dl>

  <!-- Grand Prix par Grand Prix -->
  <section class="session-view" aria-labelledby="titre-saison-pilote">
    <div class="session-head">
      <h2 id="titre-saison-pilote">Grand Prix par Grand Prix</h2>
    </div>
    <table class="res-table saison-table">
      <caption class="visually-hidden">Résultats de <?= htmlspecialchars($p['name'], ENT_QUOTES) ?> en <?= (int)$year ?></caption>
      <thead>
        <tr>
          <th scope="col" class="c-pos"><abbr title="Manche">M.</abbr></th>
          <th scope="col">Grand Prix</th>
          <th scope="col" class="c-num"><abbr title="Qualifications">Qualif.</abbr></th>
          <?php if ($fiche['has_sprints']): ?>
            <th scope="col" class="c-num">Sprint</th>
          <?php endif; ?>
          <th scope="col" class="c-num">Course</th>
          <th scope="col" class="c-num c-pts"><abbr title="Points">Pts</abbr></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($fiche['rounds'] as $r): ?>
          <tr<?= $r['absent'] ? ' class="is-out"' : (($r['race']['position'] ?? null) === 1 ? ' class="is-first"' : '') ?>>
            <td class="c-pos"><?= (int)$r['round'] ?></td>
            <th scope="row"><?= meeting_link_html($r) ?></th>
            <?php if ($r['absent']): ?>
              <td class="c-num"></td>
              <?php if ($fiche['has_sprints']): ?><td class="c-num"></td><?php endif; ?>
              <td class="c-num c-temps">Absent</td>
              <td class="c-num c-pts"></td>
            <?php else: ?>
              <td class="c-num c-temps"><?= htmlspecialchars($position($r['qualifying']), ENT_QUOTES) ?></td>
              <?php if ($fiche['has_sprints']): ?>
                <td class="c-num c-temps"><?= htmlspecialchars($position($r['sprint']), ENT_QUOTES) ?></td>
              <?php endif; ?>
              <td class="c-num c-temps"><?= htmlspecialchars($position($r['race']), ENT_QUOTES) ?></td>
              <td class="c-num c-pts"><?= htmlspecialchars(format_points($r['points'] ?: null), ENT_QUOTES) ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <script src="<?= asset('script/team-colours.js') ?>"></script>
<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';

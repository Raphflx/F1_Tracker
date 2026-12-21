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
    try {
        $fiche = f1_get_driver_season($year, $number);
        if ($fiche === null) {
            http_response_code(404);
        }
    } catch (Throwable $e) {
        error_log('[F1Tracker] driver.php : ' . $e->getMessage());
        $errorMessage = 'La fiche du pilote n’a pas pu être chargée depuis OpenF1. Réessayez dans quelques minutes.';
    }
}

$navSection = 'drivers.php';
$pageTitle = ($fiche ? $fiche['driver']['name'] . ' – Saison ' . $year : 'Pilote') . ' – F1 Tracker';
if ($fiche) {
    $pageDescription = 'Saison ' . $year . ' de ' . $fiche['driver']['name'] . ' : résultats Grand Prix par Grand Prix, victoires, podiums et place au championnat.';
}

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';

$statuts = ['dnf' => 'Abandon', 'dns' => 'Non partant', 'dsq' => 'Disqualifié'];
/** Position d'une session : « 1 », « Abandon »… ou vide si pas de résultat. */
$position = static fn(?array $r): string => $r === null ? '' : ($r['status'] !== 'classified' ? $statuts[$r['status']] : (string)($r['position'] ?? '—'));
?>

<a class="back-link" href="drivers.php?year=<?= (int)$year ?>"><?= icon('chevron-left') ?>Pilotes <?= (int)$year ?></a>

<?php if ($errorMessage): ?>
  <p class="notice" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES) ?></p>
<?php elseif (!$fiche): ?>
  <div class="empty-state">
    <p>Aucun résultat pour ce pilote en <?= (int)$year ?>. Choisissez un pilote dans la <a href="drivers.php?year=<?= (int)$year ?>">liste des pilotes <?= (int)$year ?></a>.</p>
  </div>
<?php else: ?>
  <?php $p = $fiche['driver']; $st = $fiche['stats']; ?>

  <header class="page-head driver-head"<?= $p['team_colour'] ? ' data-team-colour="' . htmlspecialchars($p['team_colour'], ENT_QUOTES) . '"' : '' ?>>
    <p class="driver-number" aria-hidden="true"><?= (int)$p['number'] ?></p>
    <div>
      <h1 class="display display--l"><?= htmlspecialchars($p['name'], ENT_QUOTES) ?></h1>
      <p class="lead driver-meta">
        <span class="st-team-bar" aria-hidden="true"></span>
        <?= htmlspecialchars($p['team'] ?: 'Écurie inconnue', ENT_QUOTES) ?>, n° <?= (int)$p['number'] ?>, saison <?= (int)$year ?>
      </p>
    </div>
  </header>

  <!-- Bilan de la saison -->
  <dl class="driver-stats">
    <div class="driver-stat driver-stat--main">
      <dt>Championnat</dt>
      <dd>
        <?php if ($fiche['standing'] && $fiche['standing']['position']): ?>
          <span class="ds-value"><?= (int)$fiche['standing']['position'] ?><sup><?= (int)$fiche['standing']['position'] === 1 ? 'er' : 'e' ?></sup></span>
          <span class="ds-detail"><?= htmlspecialchars(format_points($fiche['standing']['points']) ?: '0', ENT_QUOTES) ?> points</span>
        <?php else: ?>
          <span class="ds-value">—</span><span class="ds-detail">Classement non publié</span>
        <?php endif; ?>
      </dd>
    </div>
    <?php foreach (['wins' => 'Victoires', 'podiums' => 'Podiums', 'poles' => 'Pole positions', 'dnfs' => 'Abandons'] as $cle => $libelle): ?>
      <div class="driver-stat">
        <dt><?= $libelle ?></dt>
        <dd>
          <span class="ds-value"><?= (int)$st[$cle] ?></span>
          <span class="ds-detail">sur <?= (int)$st['races'] ?> course<?= $st['races'] > 1 ? 's' : '' ?></span>
        </dd>
      </div>
    <?php endforeach; ?>
  </dl>

  <!-- Grand Prix par Grand Prix -->
  <section class="championship-panel driver-rounds" aria-labelledby="titre-saison-pilote">
    <div class="championship-head">
      <h2 id="titre-saison-pilote">Grand Prix par Grand Prix</h2>
      <?php if ($st['best']): ?>
        <p class="meta">Meilleur résultat : <?= (int)$st['best'] ?><?= $st['best'] === 1 ? 'er' : 'e' ?></p>
      <?php endif; ?>
    </div>
    <div class="results-scroll">
      <table class="results-table driver-table">
        <caption class="visually-hidden">Résultats de <?= htmlspecialchars($p['name'], ENT_QUOTES) ?> en <?= (int)$year ?></caption>
        <thead>
          <tr>
            <th scope="col" class="rt-pos">Manche</th>
            <th scope="col">Grand Prix</th>
            <th scope="col" class="rt-num dt-quali">Qualif.</th>
            <?php if ($fiche['has_sprints']): ?>
              <th scope="col" class="rt-num dt-sprint">Sprint</th>
            <?php endif; ?>
            <th scope="col" class="rt-num">Course</th>
            <th scope="col" class="rt-num">Pts</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($fiche['rounds'] as $r): ?>
            <?php
              $flag = country_flag_path($r['country_code'] ?? null);
              $classe = $r['absent'] ? ' class="is-out"' : (($r['race']['position'] ?? null) === 1 ? ' class="is-win"' : '');
            ?>
            <tr<?= $classe ?>>
              <td class="rt-pos"><?= (int)$r['round'] ?></td>
              <th scope="row" class="dt-gp">
                <a href="grandprix.php?meeting_key=<?= (int)$r['meeting_key'] ?>">
                  <?php if ($flag): ?><img class="flag" src="<?= htmlspecialchars($flag, ENT_QUOTES) ?>" alt="" width="20" height="15" loading="lazy"><?php endif; ?>
                  <span><?= htmlspecialchars($r['meeting_name'], ENT_QUOTES) ?></span>
                </a>
              </th>
              <?php if ($r['absent']): ?>
                <td class="rt-num dt-quali"></td>
                <?php if ($fiche['has_sprints']): ?><td class="rt-num dt-sprint"></td><?php endif; ?>
                <td class="rt-num dt-absent">Absent</td>
                <td class="rt-num rt-points"></td>
              <?php else: ?>
                <td class="rt-num dt-quali"><?= htmlspecialchars($position($r['qualifying']), ENT_QUOTES) ?></td>
                <?php if ($fiche['has_sprints']): ?>
                  <td class="rt-num dt-sprint"><?= htmlspecialchars($position($r['sprint']), ENT_QUOTES) ?></td>
                <?php endif; ?>
                <td class="rt-num dt-race"><?= htmlspecialchars($position($r['race']), ENT_QUOTES) ?></td>
                <td class="rt-num rt-points"><?= htmlspecialchars(format_points($r['points'] ?: null), ENT_QUOTES) ?></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <script src="<?= asset('script/team-colours.js') ?>"></script>
<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';

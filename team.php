<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Fiche écurie (team.php)
|--------------------------------------------------------------------------
| - Saison d'une écurie (?year=, ?nom= : nom OpenF1 exact, ex. « Red Bull Racing ») :
|   place au championnat des constructeurs, bilan, pilotes, Grand Prix par Grand Prix
| - Dernières actualités : lib/news.php (Google Actualités, titre + média + date + lien)
| - Données : f1_get_team_season() (mêmes caches que drivers.php et driver.php)
*/

require_once __DIR__ . '/lib/openf1.php';
require_once __DIR__ . '/lib/news.php';

$year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT, ['options' => ['min_range' => 2023, 'max_range' => 2100]]);
$year = is_int($year) ? $year : (int)date('Y');
$nom  = trim((string)filter_input(INPUT_GET, 'nom'));
$nom  = mb_substr($nom, 0, 60);

$errorMessage = null;
$fiche = null;
$actualites = null;

if ($nom === '') {
    http_response_code(400);
    $errorMessage = 'Aucune écurie indiquée. Choisissez une écurie dans la liste des pilotes et écuries.';
} else {
    page_attente('Fiche écurie', 'drivers.php'); // cache vide : la page s'affiche avant ses données
    try {
        $fiche = f1_get_team_season($year, $nom);
        if ($fiche === null) {
            http_response_code(404);
        } else {
            $actualites = team_news($fiche['team']);
        }
    } catch (Throwable $e) {
        error_log('[F1Tracker] team.php : ' . $e->getMessage());
        $errorMessage = 'La fiche de l’écurie n’a pas pu être chargée depuis OpenF1.';
    }
}

$navSection = 'drivers.php';
$pageTitle = ($fiche ? $fiche['team'] . ' – Saison ' . $year : 'Écurie') . ' – F1 Tracker';
if ($fiche) {
    $pageDescription = 'Saison ' . $year . ' de l’écurie ' . $fiche['team'] . ' : place au championnat, pilotes, résultats Grand Prix par Grand Prix et dernières actualités.';
}

// En-tête après le chargement des données : il peut signaler des données de secours
require __DIR__ . '/includes/header.php';

$rang = static fn(int $p): string => $p . ($p === 1 ? 'er' : 'e');
$urlIci = 'team.php?year=' . (int)$year . '&nom=' . rawurlencode($nom);
?>

<a class="back-link" href="drivers.php?year=<?= (int)$year ?>"><?= icon('chevron-left') ?>Pilotes et écuries <?= (int)$year ?></a>

<?php if ($errorMessage): ?>
  <?php if ($nom === ''): ?>
    <p class="notice" role="alert"><?= htmlspecialchars($errorMessage, ENT_QUOTES) ?></p>
  <?php else: ?>
    <?= retry_notice_html($errorMessage, $urlIci) ?>
  <?php endif; ?>
<?php elseif (!$fiche): ?>
  <div class="empty-state">
    <p>Aucune écurie de ce nom en <?= (int)$year ?>. Choisissez-en une dans la <a href="drivers.php?year=<?= (int)$year ?>">liste des pilotes et écuries <?= (int)$year ?></a>.</p>
  </div>
<?php else: $st = $fiche['stats']; ?>

  <header class="driver-head team-head"<?= $fiche['team_colour'] ? ' data-team-colour="' . htmlspecialchars($fiche['team_colour'], ENT_QUOTES) . '"' : '' ?>>
    <span class="team-bar" aria-hidden="true"></span>
    <div>
      <h1 class="display"><?= htmlspecialchars($fiche['team'], ENT_QUOTES) ?></h1>
      <p class="gp-lieu">Saison <?= (int)$year ?><?= $fiche['complete'] && $fiche['position'] === 1 ? ', championne des constructeurs' : '' ?></p>
    </div>
  </header>

  <!-- Bilan de la saison (cumul de ses pilotes) -->
  <dl class="bilan">
    <div>
      <dt>Constructeurs</dt>
      <dd><?= $fiche['position'] !== null ? $rang($fiche['position']) . ', ' . htmlspecialchars(format_points($fiche['points']) ?: '0', ENT_QUOTES) . ' points' : 'Non publié' ?></dd>
    </div>
    <?php foreach (['rounds' => 'Grands Prix', 'wins' => 'Victoires', 'podiums' => 'Podiums', 'poles' => 'Pole positions', 'dnfs' => 'Abandons'] as $cle => $libelle): ?>
      <div><dt><?= $libelle ?></dt><dd><?= (int)$st[$cle] ?></dd></div>
    <?php endforeach; ?>
  </dl>

  <div class="team-grid">
    <!-- Pilotes de l'écurie -->
    <section class="team-pilotes" aria-labelledby="titre-pilotes-ecurie">
      <div class="session-head">
        <h2 id="titre-pilotes-ecurie">Pilotes</h2>
      </div>
      <table class="res-table pilotes-table">
        <caption class="visually-hidden">Pilotes de <?= htmlspecialchars($fiche['team'], ENT_QUOTES) ?> en <?= (int)$year ?></caption>
        <thead>
          <tr>
            <th scope="col" class="c-numero"><abbr title="Numéro">N°</abbr></th>
            <th scope="col">Pilote</th>
            <th scope="col" class="c-num">Place</th>
            <th scope="col" class="c-num c-pts">Points</th>
          </tr>
        </thead>
        <tbody<?= $fiche['team_colour'] ? ' data-team-colour="' . htmlspecialchars($fiche['team_colour'], ENT_QUOTES) . '"' : '' ?>>
          <?php foreach ($fiche['drivers'] as $p): ?>
            <tr>
              <td class="c-numero"><?= (int)$p['key'] ?></td>
              <th scope="row"><?= driver_name_html($p, 'driver.php?year=' . (int)$year . '&number=' . (int)$p['key']) ?></th>
              <td class="c-num"><?= ($p['position'] ?? null) !== null ? $rang((int)$p['position']) : absent_html() ?></td>
              <td class="c-num c-pts"><?= ($p['points'] ?? null) !== null ? htmlspecialchars(format_points($p['points']) ?: '0', ENT_QUOTES) : absent_html() ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <!-- Grand Prix par Grand Prix -->
    <section class="team-rounds" aria-labelledby="titre-saison-ecurie">
      <div class="session-head">
        <h2 id="titre-saison-ecurie">Grand Prix par Grand Prix</h2>
      </div>
      <table class="res-table saison-table">
        <caption class="visually-hidden">Résultats de <?= htmlspecialchars($fiche['team'], ENT_QUOTES) ?> en <?= (int)$year ?></caption>
        <thead>
          <tr>
            <th scope="col" class="c-pos"><abbr title="Manche">M.</abbr></th>
            <th scope="col">Grand Prix</th>
            <th scope="col">Meilleure voiture</th>
            <th scope="col" class="c-num c-pts"><abbr title="Points">Pts</abbr></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($fiche['rounds'] as $r): ?>
            <tr class="team-round<?= $r['absent'] ? ' is-out' : (($r['best']['position'] ?? null) === 1 ? ' is-first' : '') ?>">
              <td class="c-pos"><?= (int)$r['round'] ?></td>
              <th scope="row"><?= meeting_link_html($r) ?></th>
              <?php if ($r['absent']): ?>
                <td class="c-temps">Absente</td>
                <td class="c-num c-pts"></td>
              <?php else: ?>
                <td class="c-temps"><?= $r['best'] ? $rang((int)$r['best']['position']) . ', ' . htmlspecialchars($r['best']['name'], ENT_QUOTES) : 'Aucune voiture classée' ?></td>
                <td class="c-num c-pts"><?= htmlspecialchars(format_points($r['points'] ?: null), ENT_QUOTES) ?></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <!-- Dernières actualités (Google Actualités) -->
    <section class="team-news" aria-labelledby="titre-actualites">
      <div class="session-head">
        <h2 id="titre-actualites">Dernières actualités</h2>
      </div>
      <?php if ($actualites === null): ?>
        <?= retry_notice_html('Les actualités ne sont pas disponibles pour le moment.', $urlIci, 'status') ?>
      <?php elseif (!$actualites): ?>
        <p class="meta team-news-vide">Aucun article ces 30 derniers jours.</p>
      <?php else: ?>
        <ul class="news-list">
          <?php foreach ($actualites as $a): ?>
            <li class="news-item">
              <a class="news-link" href="<?= htmlspecialchars($a['url'], ENT_QUOTES) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars($a['title'], ENT_QUOTES) ?><span class="visually-hidden"> (nouvel onglet)</span></a>
              <span class="news-meta"><?= htmlspecialchars($a['source'], ENT_QUOTES) ?> · <time datetime="<?= htmlspecialchars($a['date'], ENT_QUOTES) ?>"><?= htmlspecialchars(format_relative_fr($a['date']), ENT_QUOTES) ?></time></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <p class="meta team-news-source">Articles trouvés par Google Actualités ; chaque lien ouvre le site du média.</p>
      <?php endif; ?>
    </section>
  </div>

  <script src="<?= asset('script/team-colours.js') ?>"></script>
<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';

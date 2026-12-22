<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Crédits & Mentions
|--------------------------------------------------------------------------
| - Présente les sources de données
| - Précise les droits, licences et avertissements légaux
| - Centralisé et structuré pour une lecture claire
*/

require_once __DIR__ . '/lib/text.php';

$pageTitle = 'Crédits et mentions – F1 Tracker';
require __DIR__ . '/includes/header.php';
?>

<header class="gp-head">
  <h1 class="display">Crédits et mentions</h1>
</header>

<div class="prose">
  <section aria-labelledby="titre-projet">
    <h2 id="titre-projet">Projet</h2>
    <p>
      F1 Tracker est un projet personnel, développé à des fins pédagogiques et expérimentales.
      Il présente de façon lisible les informations du championnat du monde de Formule 1 :
      calendrier, horaires, résultats, pneus et championnats.
    </p>
  </section>

  <section aria-labelledby="titre-sources">
    <h2 id="titre-sources">Sources de données</h2>
    <p>
      Les données de ce site proviennent de l’API non officielle
      <a href="https://openf1.org" target="_blank" rel="noopener">OpenF1</a> :
    </p>
    <ul>
      <li>calendrier des Grands Prix ;</li>
      <li>sessions (essais, qualifications, sprint, course) ;</li>
      <li>résultats, grilles de départ, pneus et championnats ;</li>
      <li>données météo ;</li>
      <li>événements de course (direction de course).</li>
    </ul>
    <p>
      Ces données sont généralement fiables, mais elles peuvent présenter des retards
      ou des incohérences selon les événements.
    </p>
  </section>

  <section aria-labelledby="titre-droits">
    <h2 id="titre-droits">Droits et propriété intellectuelle</h2>
    <p>
      F1, Formula 1, les noms des Grands Prix, les circuits, les équipes, les pilotes
      ainsi que leurs logos sont des marques déposées et des éléments protégés
      appartenant à leurs propriétaires respectifs.
    </p>
    <p>
      Ce site n’est ni affilié, ni sponsorisé, ni approuvé par Formula 1,
      la FIA, les équipes ou les pilotes.
    </p>
  </section>

  <section aria-labelledby="titre-licence">
    <h2 id="titre-licence">Licence du contenu</h2>
    <p>
      Le contenu original de ce site (structure, textes, code) est mis à disposition sous licence
      <a href="https://creativecommons.org/licenses/by-nc-sa/4.0/deed.fr" target="_blank" rel="noopener">Creative Commons
      Attribution, Pas d’Utilisation Commerciale, Partage dans les Mêmes Conditions 4.0</a>.
    </p>
    <p>© <?= date('Y') ?> Chappe Raphaël</p>
  </section>

  <section aria-labelledby="titre-plans">
    <h2 id="titre-plans">Plans des circuits</h2>
    <p>
      Les plans des circuits sont dessinés par ce site à partir des positions GPS d’une voiture
      pendant un tour de qualification, fournies par OpenF1 : forme de la piste, limites des trois
      secteurs chronométrés et ligne de départ. Ce ne sont pas les plans officiels.
    </p>
  </section>

  <section aria-labelledby="titre-drapeaux">
    <h2 id="titre-drapeaux">Drapeaux</h2>
    <p>
      Les drapeaux viennent de
      <a href="https://github.com/lipis/flag-icons" target="_blank" rel="noopener">flag-icons</a>,
      © Panayiotis Lipiridis, distribué sous
      <a href="img/drapeaux/LICENSE-flag-icons.txt">licence MIT</a>,
      convertis en images légères pour ce site.
    </p>
  </section>

  <section aria-labelledby="titre-typo">
    <h2 id="titre-typo">Typographie</h2>
    <p>
      Le site utilise la police Archivo, d’Omnibus-Type, distribuée sous
      <a href="https://openfontlicense.org" target="_blank" rel="noopener">SIL Open Font License 1.1</a>
      et hébergée sur ce site.
    </p>
  </section>
</div>

<?php
require __DIR__ . '/includes/footer.php';

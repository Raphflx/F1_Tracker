<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Footer commun du site
|--------------------------------------------------------------------------
| - Contient les mentions légales et crédits
| - Centralisé pour garantir la cohérence sur toutes les pages
*/
?>

<!-- Fin du contenu spécifique -->
</main>

<footer class="site-footer">
  <div class="site-footer-inner">
    <p>
      <a class="brand" href="index.php">F1 Tracker</a><br>
      © <?= date('Y') ?> Chappe Raphaël,
      <a href="https://creativecommons.org/licenses/by-nc-sa/4.0/deed.fr" target="_blank" rel="noopener">CC BY-NC-SA 4.0</a>
    </p>

    <div class="site-footer-notes">
      <!-- Source des données -->
      <p>
        Données de course fournies par l’API non officielle
        <a href="https://openf1.org" target="_blank" rel="noopener">OpenF1</a>.
        Une course future peut apparaître avec un léger délai après son annonce ou son déroulement.
      </p>

      <!-- Mentions liées à la F1 -->
      <p>
        F1, Formula 1, les noms des Grands Prix, ainsi que les noms et logos des écuries et des pilotes
        sont des marques appartenant à leurs propriétaires respectifs.
        Ce site est un projet non officiel, sans lien avec Formula 1, la FIA, les équipes ou les pilotes.
        <a href="credits.php">Crédits et mentions</a>
      </p>
    </div>
  </div>
</footer>

<script src="<?= asset('script/script.js') ?>"></script>
</body>
</html>

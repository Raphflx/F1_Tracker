// Tests navigateur (Playwright + Chromium) : thème, accessibilité, mobile, démo.
//   node tests/e2e.js   (E2E_PARTIE=1/2 ou E2E_SEULS=E9,E11 : voir plus bas)
// Lance la fausse API OpenF1 et le site (serveur intégré de PHP), puis exécute
// chaque test avec son résultat attendu (cf. tests/README.md).
// Prérequis : Playwright installé (npm i -D playwright && npx playwright install chromium).

const { spawn } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { chromium } = require('playwright');

const RACINE = path.join(__dirname, '..');
const MOCK_PORT = process.env.MOCK_PORT || 18181;
const APP_PORT = process.env.APP_PORT || 18190;
const BASE = `http://127.0.0.1:${APP_PORT}/`;
const ANNEE = new Date().getUTCFullYear();
const env = {
  ...process.env,
  PHP_CLI_SERVER_WORKERS: '4',
  MOCK_CTRL: fs.mkdtempSync(path.join(os.tmpdir(), 'f1-mock-')),
  F1_CACHE_DIR: path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'f1-cache-')), 'openf1'),
  F1_OPENF1_BASE_URL: `http://127.0.0.1:${MOCK_PORT}/v1`,
  F1_NEWS_BASE_URL: `http://127.0.0.1:${MOCK_PORT}`,
};

let total = 0;
let echecs = 0;
function verifier(id, libelle, attendu, obtenu) {
  total++;
  const ok = JSON.stringify(attendu) === JSON.stringify(obtenu);
  if (!ok) echecs++;
  console.log(`${ok ? 'OK   ' : 'ÉCHEC'} ${id.padEnd(4)} ${libelle}` +
    (ok ? '' : `\n       attendu : ${JSON.stringify(attendu)}\n       obtenu  : ${JSON.stringify(obtenu)}`));
}

const PAGES = [`driver.php?year=${ANNEE}&number=12`, 'drivers.php', `team.php?year=${ANNEE}&nom=%C3%89curie+1`, 'championship.php', 'championship.php?pilotes=tout', 'index.php', 'calendar_year.php', `calendar.php?year=${ANNEE}`, `grandprix.php?meeting_key=${ANNEE * 100 + 9}`,
  `grandprix.php?meeting_key=${ANNEE * 100 + 8}`, `grandprix.php?meeting_key=${ANNEE * 100 + 8}&session=${ANNEE * 1000 + 83}`,
  'livetiming.php', 'livetiming.php?demo=live', 'livetiming.php?demo=finished', 'credits.php'];
const SOMBRE = 'rgb(15, 20, 23)';
const CLAIR = 'rgb(236, 239, 241)';

// E2E_PARTIE=1/2 et 2/2 (ports différents) : la suite en deux processus, deux fois plus vite.
// E2E_SEULS=E9,E11 : seulement ces tests.
const [PARTIE, PARTIES] = (process.env.E2E_PARTIE || '1/1').split('/').map(Number);
const SEULS = process.env.E2E_SEULS ? process.env.E2E_SEULS.split(',') : null;
let bloc = 0;
const partie = (id) => (SEULS ? SEULS.includes(id) : bloc++ % PARTIES === PARTIE - 1);

(async () => {
  const serveurs = [
    spawn('php', ['-S', `127.0.0.1:${MOCK_PORT}`, 'tests/mock-openf1.php'], { cwd: RACINE, env, stdio: 'ignore' }),
    spawn('php', ['-S', `127.0.0.1:${APP_PORT}`], { cwd: RACINE, env, stdio: 'ignore' }),
  ];
  await new Promise((r) => setTimeout(r, 1000));
  // Un port déjà pris (ancien serveur) fausserait tous les tests : on s'arrête
  if (serveurs.some((s) => s.exitCode !== null)) {
    console.error(`Port ${MOCK_PORT} ou ${APP_PORT} déjà utilisé : arrêtez l'ancien serveur (ou changez MOCK_PORT / APP_PORT).`);
    serveurs.forEach((s) => s.kill());
    process.exit(2);
  }
  // Cache rempli d'avance, comme en temps normal ; cache vide : E29
  const vider = () => fs.existsSync(env.F1_CACHE_DIR) && fs.readdirSync(env.F1_CACHE_DIR).filter((f) => f.endsWith('.php')).forEach((f) => fs.unlinkSync(path.join(env.F1_CACHE_DIR, f)));
  const remplir = async () => { for (const page of PAGES) await (await fetch(BASE + page, { headers: { 'X-F1-Complet': '1' } })).text(); };
  await remplir();
  const navigateur = await chromium.launch();

  try {
    // --- E1 Thème : premier rendu, bascule, mémorisation, retour au système -----
    if (partie('E1')) {
      const ctx = await navigateur.newContext({ colorScheme: 'dark' });
      const p = await ctx.newPage();
      await p.addInitScript(() => {
        document.addEventListener('readystatechange', () => {
          if (document.readyState === 'interactive') window.__fond = getComputedStyle(document.body).backgroundColor;
        });
      });
      const etat = () => p.evaluate(() => [window.__fond, localStorage.getItem('f1-theme'),
        document.querySelector('[data-theme-toggle]').getAttribute('aria-pressed')]);
      await p.goto(BASE + 'index.php');
      const e0 = await etat();
      await p.click('[data-theme-toggle]');
      await p.reload();
      const e1 = await etat();
      await p.click('[data-theme-toggle]');
      await p.reload();
      const e2 = await etat();
      verifier('E1', 'Thème : sombre (système) → clair mémorisé au 1er rendu → retour au système',
        [[SOMBRE, null, 'true'], [CLAIR, 'light', 'false'], [SOMBRE, null, 'true']], [e0, e1, e2]);
      await ctx.close();
    }

    // --- E2 à E4 : toutes les pages, deux thèmes, deux largeurs ------------------
    if (partie('E2')) {
    const erreurs = [];
    const debordements = [];
    const petitesCibles = [];
    for (const colorScheme of ['light', 'dark']) {
      for (const largeur of [1440, 375]) {
        const ctx = await navigateur.newContext({ viewport: { width: largeur, height: 900 }, colorScheme,
          ...(largeur === 375 ? { isMobile: true, hasTouch: true } : {}) });
        const p = await ctx.newPage();
        p.on('pageerror', (e) => erreurs.push(e.message));
        p.on('console', (m) => m.type() === 'error' && erreurs.push(m.text()));
        for (const page of PAGES) {
          await p.goto(BASE + page, { waitUntil: 'networkidle' });
          if (largeur !== 375) continue;
          if (await p.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth)) {
            debordements.push(page);
          }
          const petites = await p.evaluate(() => {
            const sel = 'a[href], button, select, input, summary';
            const dansPhrase = (el) => el.tagName === 'A' && getComputedStyle(el).display === 'inline' && el.closest('p, li, dd');
            return [...document.querySelectorAll(sel)]
              .filter((el) => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0; })
              .filter((el) => !el.classList.contains('visually-hidden') && !dansPhrase(el))
              // Case à cocher dans son étiquette : la cible est l'étiquette entière
              .map((el) => (el.matches('input[type=checkbox], input[type=radio]') && el.closest('label')) || el)
              .filter((el) => { const r = el.getBoundingClientRect(); return r.width < 44 || r.height < 44; })
              .map((el) => `${el.tagName.toLowerCase()} « ${el.textContent.trim().slice(0, 20)} »`);
          });
          petites.forEach((c) => petitesCibles.push(`${page} : ${c}`));
        }
        await ctx.close();
      }
    }
    verifier('E2', 'Aucune erreur JS (15 pages × 2 thèmes × 2 largeurs)', [], erreurs);
    verifier('E3', 'Aucun débordement horizontal à 375 px', [], debordements);
    verifier('E4', 'Cibles tactiles ≥ 44 × 44 px à 375 px (hors liens dans une phrase)', [], petitesCibles);
    }

    // --- E5 / E6 Pulsation sur changement (données modifiées au 2e chargement) ----
    if (partie('E5')) for (const [id, reducedMotion, attendu] of [['E5', 'no-preference', ['up', 'down', 'pit', 'best']], ['E6', 'reduce', []]]) {
      const p = await navigateur.newPage({ reducedMotion });
      let n = 0;
      await p.route('**/api/livetiming_classification.php*', async (route) => {
        const res = await route.fetch();
        const json = await res.json();
        if (n++ > 0) {
          const d = json.data;
          [d[0], d[1]] = [d[1], d[0]]; d[0].position = 1; d[1].position = 2;
          d[2].pit_count += 1; d[2].compound = 'MEDIUM';
          d.forEach((r) => { r.has_overall_best = false; }); d[4].has_overall_best = true;
        }
        await route.fulfill({ response: res, json });
      });
      await p.goto(BASE + 'livetiming.php?demo=live&tour=30', { waitUntil: 'networkidle' });
      await p.click('[data-refresh]');
      await p.waitForTimeout(400);
      const anims = await p.evaluate(() => document.getAnimations()
        .filter((a) => a.animationName === 'pulse')
        .map((a) => ['up', 'down', 'pit', 'best'].find((v) => a.effect.target.classList.contains('pulse--' + v))));
      verifier(id, `Pulsation (${reducedMotion}) : dépassement, arrêt, meilleur tour`, attendu, [...new Set(anims)].sort((a, b) => attendu.indexOf(a) - attendu.indexOf(b)));
      await p.close();
    }

    // --- E7 Détails dépliés conservés après « Actualiser » ------------------------
    if (partie('E7')) {
      const p = await navigateur.newPage();
      await p.goto(BASE + 'livetiming.php?demo=live&tour=20', { waitUntil: 'networkidle' });
      await p.click('.standing:nth-child(3) summary');
      await p.click('[data-refresh]');
      await p.waitForTimeout(600);
      verifier('E7', 'Ligne dépliée conservée après « Actualiser »', [1, true],
        [await p.locator('.standing details[open]').count(), await p.locator('.standing:nth-child(3) details').evaluate((d) => d.open)]);
      await p.close();
    }

    // --- E8 Navigation en cascade --------------------------------------------------
    if (partie('E8')) {
      const p = await navigateur.newPage();
      await p.goto(BASE + 'livetiming.php', { waitUntil: 'networkidle' });
      await p.selectOption('[data-picker=year]', String(ANNEE - 1));
      await p.waitForResponse((r) => r.url().includes('api/meeting.php'));
      await p.waitForTimeout(200);
      await p.selectOption('[data-picker=meeting]', String((ANNEE - 1) * 100 + 6));
      await p.waitForResponse((r) => r.url().includes('api/meeting.php'));
      await p.waitForTimeout(200);
      const sessions = await p.$$eval('[data-picker=session] option', (o) => o.length);
      await p.click('.session-picker button');
      await p.waitForLoadState('networkidle');
      verifier('E8', 'Cascade : saison précédente > Grand Prix d’Italie > session affichée', [5, 'Grand Prix d’Italie', 'Course'],
        [sessions, (await p.textContent('.live-gp')).trim(), (await p.textContent('.live-head h1')).trim()]);
      await p.close();
    }

    // --- E9 Zoom du plan au clavier : fenêtre modale qui retient le focus -----------
    if (partie('E9')) {
      const p = await navigateur.newPage();
      await p.goto(BASE + `grandprix.php?meeting_key=${ANNEE * 100 + 9}`, { waitUntil: 'networkidle' });
      const ouverte = () => p.evaluate(() => {
        const m = document.querySelector('.image-modal');
        return !!m && (m.open === true || m.classList.contains('open'));
      });
      await p.focus('.circuit-zoom');
      await p.keyboard.press('Enter');
      const ouvert = [await ouverte(), await p.evaluate(() => document.activeElement.classList.contains('image-modal-close'))];
      // Tab et Maj+Tab ne doivent jamais atteindre la page derrière la fenêtre
      const dedans = [];
      for (const touche of ['Tab', 'Tab', 'Tab', 'Shift+Tab', 'Shift+Tab', 'Shift+Tab']) {
        await p.keyboard.press(touche);
        dedans.push(await p.evaluate(() => !!document.activeElement.closest('.image-modal')
          || document.activeElement === document.body));
      }
      await p.keyboard.press('Escape');
      const ferme = [await ouverte(), await p.evaluate(() => document.activeElement.classList.contains('circuit-zoom'))];
      verifier('E9', 'Zoom du plan : Entrée ouvre (focus sur Fermer), Tab reste dans la fenêtre, Échap ferme (focus rendu)',
        [[true, true], [true, true, true, true, true, true], [false, true]], [ouvert, dedans, ferme]);
      await p.close();
    }

    // --- E13 Focus jamais caché par la barre d'onglets mobile (WCAG 2.4.11) ---------
    if (partie('E13')) {
      const masques = [];
      const ctx = await navigateur.newContext({ viewport: { width: 375, height: 700 }, isMobile: true, hasTouch: true });
      const p = await ctx.newPage();
      for (const page of ['championship.php', `driver.php?year=${ANNEE}&number=12`, `calendar.php?year=${ANNEE}`,
        `grandprix.php?meeting_key=${ANNEE * 100 + 8}`, 'livetiming.php?demo=live']) {
        await p.goto(BASE + page, { waitUntil: 'networkidle' });
        for (let i = 0; i < 60; i++) {
          await p.keyboard.press('Tab');
          const cache = await p.evaluate(() => {
            const el = document.activeElement;
            const nav = document.querySelector('.site-nav');
            const actions = document.querySelector('.live-actions');
            if (!el || el === document.body || !nav || nav.contains(el) || (actions && actions.contains(el))) return null;
            // Chevauchement réel avec la barre d'onglets ou la barre d'actions collante du live
            const r = el.getBoundingClientRect();
            const couvre = (b) => { const c = b.getBoundingClientRect();
              return r.bottom > c.top + 1 && r.top < c.bottom - 1 && r.right > c.left && r.left < c.right; };
            return r.height > 0 && (couvre(nav) || (actions && couvre(actions)))
              ? `${el.tagName.toLowerCase()} « ${el.textContent.trim().slice(0, 20)} »` : null;
          });
          if (cache) masques.push(`${page} : ${cache}`);
        }
      }
      verifier('E13', 'Mobile : aucun élément focalisé au clavier sous la barre d\'onglets (5 pages dont le live, 60 tabulations)', [], masques);
      await ctx.close();
    }

    // --- E14 Accessibilité automatique (axe-core) : 0 défaut ---------------------------
    if (partie('E14')) {
      let axe = null;
      try { axe = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8'); } catch (_) { /* absent */ }
      const defauts = axe ? [] : ['axe-core absent : lancer « npm install » à la racine'];
      for (const [colorScheme, largeur] of axe ? [['light', 1440], ['dark', 375]] : []) {
        const ctx = await navigateur.newContext({ viewport: { width: largeur, height: 900 }, colorScheme,
          ...(largeur === 375 ? { isMobile: true, hasTouch: true } : {}) });
        const p = await ctx.newPage();
        for (const page of PAGES) {
          await p.goto(BASE + page, { waitUntil: 'networkidle' });
          // Contenu replié compris : on ouvre tous les blocs dépliables
          await p.evaluate(() => document.querySelectorAll('details').forEach((d) => { d.open = true; }));
          await p.waitForTimeout(300);
          await p.addScriptTag({ content: axe });
          const r = await p.evaluate(async () => (await window.axe.run(document, { resultTypes: ['violations'] }))
            .violations.map((v) => `${v.id} (${v.nodes.map((n) => n.target.join(' ')).slice(0, 2).join(', ')})`));
          r.forEach((v) => defauts.push(`${colorScheme} ${largeur} ${page} : ${v}`));
        }
        await ctx.close();
      }
      verifier('E14', 'axe-core : aucun défaut d\'accessibilité (15 pages, clair 1440 px et sombre 375 px, blocs dépliés)', [], defauts);
    }

    // --- E22 Pilotes : barre d'onglets mobile (4, sans live timing), clic sur un pilote → sa fiche ---
    if (partie('E22')) {
      const ctx = await navigateur.newContext({ viewport: { width: 375, height: 800 }, isMobile: true, hasTouch: true });
      const p = await ctx.newPage();
      await p.goto(BASE + 'index.php');
      const onglets = await p.$$eval('.site-nav a', (l) => l.filter((a) => a.getBoundingClientRect().width > 0)
        .map((a) => a.innerText.trim()));  // texte visible (« Pilotes » seul en mobile)
      const onglet = p.locator('.site-nav a[href="drivers.php"]');
      if (await onglet.count()) { await onglet.click(); await p.waitForLoadState('networkidle'); }
      const premier = p.locator('.res-pilote').first();
      const attendu = (await premier.count()) ? (await premier.textContent()).trim() : null;
      if (attendu) { await premier.click(); await p.waitForLoadState('networkidle'); }
      verifier('E22', 'Mobile : 4 onglets dont « Pilotes » ; liste → clic sur le 1er pilote → sa fiche',
        [['Accueil', 'Calendrier', 'Pilotes', 'Championnat'], true],
        [onglets, attendu !== null && (await p.textContent('h1')).trim() === attendu]);
      await ctx.close();
    }

    // --- E23 Tablette : l'en-tête (marque, liens, outils) tient sans débordement ni retour à la ligne ---
    if (partie('E23')) {
      const defauts = [];
      for (const largeur of [660, 768, 900, 1024, 1030]) {
        const p = await navigateur.newPage({ viewport: { width: largeur, height: 600 } });
        await p.goto(BASE + 'drivers.php', { waitUntil: 'networkidle' });
        const r = await p.evaluate(() => {
          const entete = document.querySelector('.site-header-inner');
          const liens = [...document.querySelectorAll('.site-nav a')].filter((a) => a.getBoundingClientRect().width > 0);
          return { coupe: entete.scrollWidth > entete.clientWidth || document.documentElement.scrollWidth > document.documentElement.clientWidth,
            surDeuxLignes: liens.filter((a) => a.querySelector('span').getClientRects().length > 1
              || a.querySelector('span').getBoundingClientRect().height > 30).map((a) => a.textContent.trim()) };
        });
        if (r.coupe) defauts.push(`${largeur} px : en-tête coupé`);
        r.surDeuxLignes.forEach((t) => defauts.push(`${largeur} px : « ${t} » sur deux lignes`));
        await p.close();
      }
      verifier('E23', 'Tablette (660 à 1024 px) : en-tête sans débordement, libellés sur une ligne', [], defauts);
    }

    // --- E24 Évolution du championnat : choix stable, limite de 8, adresse, infobulle, clavier ---
    if (partie('E24')) {
      const p = await navigateur.newPage({ viewport: { width: 1280, height: 900 } });
      await p.goto(BASE + 'championship.php', { waitUntil: 'networkidle' });
      const etat = () => p.evaluate(() => Object.fromEntries([...document.querySelectorAll('.evo-line.is-selected')]
        .map((l) => [l.dataset.numero, l.dataset.slot])));
      const defaut = await etat();
      const cases = p.locator('input[name="pilotes[]"]');
      await cases.nth(5).check();              // 6e : emplacement 6
      await cases.nth(0).uncheck();            // le 1er libère l'emplacement 1, les autres gardent le leur
      const apres = await etat();
      for (const k of [6, 7, 8]) await cases.nth(k).check();     // 8 choisis (l'emplacement 1 est repris)
      await cases.nth(9).click();                                 // 9e : refusé (la case reste décochée)
      const refus = [await cases.nth(9).isChecked(), (await p.textContent('[data-evo-message]')).trim() !== '',
        Object.keys(await etat()).length];
      const url = new URL(p.url()).searchParams.get('pilotes');
      // Acronymes visibles au bout des lignes = pilotes choisis (mis à jour sans recharger)
      const etiquettes = await p.evaluate(() => [...document.querySelectorAll('.evo-label')]
        .filter((t) => t.getBoundingClientRect().width > 0).length);
      // Survol de la dernière manche, puis flèche gauche au clavier
      await p.locator('.evo-chart').evaluate((g) => g.scrollIntoView({ block: 'center' }));
      const box = await p.locator('.evo-chart').boundingBox();
      await p.mouse.move(box.x + box.width * (696 / 760), box.y + box.height / 2);
      const bulle = await p.evaluate(() => {
        const vals = [...document.querySelectorAll('.evo-tooltip li strong')].map((s) => parseFloat(s.textContent.replace(',', '.')));
        return [document.querySelector('.evo-tooltip-titre').textContent.startsWith('Manche 7'), vals.length,
          vals.every((v, i) => i === 0 || vals[i - 1] >= v), document.querySelectorAll('.evo-dots circle').length,
          document.querySelector('.evo-crosshair').getBoundingClientRect().height > 0];
      });
      await p.focus('[data-evo-graphique]');
      await p.keyboard.press('ArrowLeft');
      await p.keyboard.press('ArrowLeft');
      const clavier = (await p.textContent('.evo-tooltip-titre')).startsWith('Manche 5'); // 7 → 6 → 5
      verifier('E24', 'Évolution : 5 par défaut ; ajout/retrait sans changer les couleurs des autres ; 9e refusé ; adresse ; infobulle triée ; clavier',
        [5, true, [false, true, 8], 8, 8, [true, 8, true, 8, true], true],
        [Object.keys(defaut).length,
         Object.entries(apres).every(([num, slot]) => defaut[num] === undefined || defaut[num] === slot) && Object.keys(apres).length === 5,
         refus, url ? url.split(',').length : 0, etiquettes, bulle, clavier]);
      await p.close();
    }

    // --- E25 Évolution, « Tout » : toutes les lignes, survol = une ligne en avant, flèches haut/bas ---
    if (partie('E25')) {
      const p = await navigateur.newPage({ viewport: { width: 1280, height: 900 } });
      await p.goto(BASE + 'championship.php', { waitUntil: 'networkidle' });
      const lien = p.locator('[data-evo-preset="tout"]');
      if (await lien.count()) await lien.click();
      const etat = await p.evaluate(() => [document.querySelector('.evo-chart').classList.contains('is-tout'),
        [...document.querySelectorAll('.evo-label')].filter((t) => t.getBoundingClientRect().width > 0).length,
        document.querySelectorAll('.evo-line.is-selected').length, new URL(location.href).searchParams.get('pilotes')]);
      // Survol à la hauteur de la ligne du 1er au classement, à la dernière manche
      await p.locator('.evo-chart').evaluate((g) => g.scrollIntoView({ block: 'center' }));
      const cible = await p.evaluate(() => {
        const l = document.querySelector('.evo-line[data-numero="12"]');
        const r = l.getBoundingClientRect();
        return { x: r.right - 2, y: r.top + 2 };
      });
      await p.mouse.move(cible.x, cible.y);
      await p.waitForTimeout(150);
      const survol = await p.evaluate(() => [document.querySelectorAll('.evo-line.is-hover').length,
        document.querySelector('.evo-line.is-hover')?.dataset.numero,
        document.querySelector('.evo-tooltip li.is-cible')?.textContent.includes('P02'),
        document.querySelector('.evo-label[data-numero="12"]').getBoundingClientRect().width > 0]);
      await p.focus('[data-evo-graphique]');
      await p.keyboard.press('ArrowDown');
      const bas = await p.evaluate(() => document.querySelector('.evo-line.is-hover')?.dataset.numero);
      // Cocher un pilote quitte le mode « Tout »
      await p.locator('input[name="pilotes[]"]').nth(3).check();
      const sortie = await p.evaluate(() => [document.querySelector('.evo-chart').classList.contains('is-tout'),
        document.querySelectorAll('.evo-line.is-selected').length]);
      verifier('E25', 'Évolution « Tout » : acronymes là où il y a la place, aucune couleur ; survol → 1 ligne en avant (P02) et son acronyme ; ↓ → pilote suivant ; cocher → sortie',
        [[true, true, 0, 'tout'], [1, '12', true, true], true, [false, 1]],
        [[etat[0], etat[1] >= 1 && etat[1] < 20, etat[2], etat[3]], survol, bas !== undefined && bas !== '12', sortie]);
      await p.close();
    }

    // --- E26 Pilotes et écuries → fiche écurie ; libellé de l'onglet selon la largeur ---------
    if (partie('E26')) {
      const p = await navigateur.newPage({ viewport: { width: 1440, height: 900 } });
      await p.goto(BASE + 'drivers.php', { waitUntil: 'networkidle' });
      const onglet1440 = (await p.locator('.site-nav a[href="drivers.php"]').innerText()).trim();
      const lienEcurie = p.locator('.team-link').first();
      const nom = (await lienEcurie.count()) ? (await lienEcurie.innerText()).trim() : null;
      if (nom) { await lienEcurie.click(); await p.waitForLoadState('networkidle'); }
      const fiche = await p.evaluate(() => [document.querySelector('h1')?.textContent.trim(),
        document.querySelectorAll('.news-item').length,
        [...document.querySelectorAll('.news-link')].every((a) => a.target === '_blank' && a.rel === 'noopener noreferrer'),
        document.querySelector('.site-nav a[aria-current="page"]')?.getAttribute('href')]);
      await p.setViewportSize({ width: 1024, height: 900 });
      const onglet1024 = (await p.locator('.site-nav a[href="drivers.php"]').innerText()).trim();
      verifier('E26', 'Pilotes et écuries : clic sur une écurie → sa fiche (8 actualités, nouvel onglet), onglet « Pilotes et écuries » / « Pilotes » à 1024 px',
        ['Pilotes et écuries', [nom, 8, true, 'drivers.php'], 'Pilotes'], [onglet1440, fiche, onglet1024]);
      await p.close();
    }

    // --- E15 Live : aucune requête tant que l'onglet est caché, reprise au retour -----
    if (partie('E15')) {
      const p = await navigateur.newPage();
      await p.clock.install();
      const n = { statut: 0, classement: 0 };
      p.on('request', (r) => {
        if (r.url().includes('api/livetiming_status')) n.statut++;
        if (r.url().includes('api/livetiming_classification')) n.classement++;
      });
      const visibilite = (cache) => p.evaluate((c) => {
        Object.defineProperty(document, 'hidden', { configurable: true, get: () => c });
        Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => (c ? 'hidden' : 'visible') });
        document.dispatchEvent(new Event('visibilitychange'));
      }, cache);
      await p.goto(BASE + 'livetiming.php?demo=live', { waitUntil: 'networkidle' });
      await p.clock.runFor(31_000);
      await p.waitForTimeout(400);
      const visible = n.statut >= 1 && n.classement >= 3; // 30 s visibles : 1 statut, ≥ 3 classements
      await visibilite(true);
      const avant = { ...n };
      await p.clock.runFor(120_000);
      await p.waitForTimeout(400);
      const pendant = { statut: n.statut - avant.statut, classement: n.classement - avant.classement };
      await visibilite(false);
      await p.waitForTimeout(600);
      const retour = { statut: n.statut - avant.statut, classement: n.classement - avant.classement };
      verifier('E15', 'Live : actualisation automatique, mise en pause onglet caché (2 min), reprise immédiate au retour',
        [true, { statut: 0, classement: 0 }, { statut: 1, classement: 1 }], [visible, pendant, retour]);
      await p.close();
    }

    // --- E16 Avis « données du … » à l'heure de Paris, quel que soit le fuseau ----------
    if (partie('E16')) {
      const ctx = await navigateur.newContext({ timezoneId: 'America/New_York' });
      const p = await ctx.newPage();
      await p.route('**/api/livetiming_status.php*', async (route) => {
        const res = await route.fetch();
        const json = await res.json();
        json.data.stale_since = '2026-12-16T13:05:00+00:00';
        await route.fulfill({ response: res, json });
      });
      await p.goto(BASE + 'livetiming.php?demo=live', { waitUntil: 'networkidle' });
      await p.click('[data-refresh]');
      await p.waitForFunction(() => !document.getElementById('lt-stale').hidden, null, { timeout: 5000 }).catch(() => {});
      verifier('E16', 'Avis de données de secours en heure de Paris (navigateur à New York)',
        'OpenF1 ne répond pas pour le moment. Affichage des données du 16/12 à 14:05.',
        (await p.textContent('#lt-stale')).trim());
      await ctx.close();
    }

    // --- E17 Couleur de la barre du navigateur mobile : suit le thème choisi --------------
    if (partie('E17')) {
      const ctx = await navigateur.newContext({ colorScheme: 'dark' });
      const p = await ctx.newPage();
      const couleurs = () => p.$$eval('meta[name="theme-color"]', (m) => m.map((x) => x.content));
      await p.goto(BASE + 'index.php');
      const systeme = await couleurs();
      await p.click('[data-theme-toggle]');
      const clair = await couleurs();
      await p.reload();
      const clairRecharge = await couleurs();
      await p.click('[data-theme-toggle]');
      const retour = await couleurs();
      verifier('E17', 'theme-color : système, thème clair forcé (et après rechargement), retour au système',
        [['#ffffff', '#182024'], ['#ffffff', '#ffffff'], ['#ffffff', '#ffffff'], ['#ffffff', '#182024']],
        [systeme, clair, clairRecharge, retour]);
      await ctx.close();
    }

    // --- E18 Navigation du live : erreur réseau signalée, choix précédent conservé ------
    if (partie('E18')) {
      const p = await navigateur.newPage();
      await p.goto(BASE + 'livetiming.php', { waitUntil: 'networkidle' });
      const etat = () => p.evaluate(() => [document.querySelector('[data-picker=year]').value,
        document.querySelectorAll('[data-picker=meeting] option').length,
        document.querySelectorAll('[data-picker=session] option').length]);
      const avant = await etat();
      await p.route('**/api/meetings.php*', (route) => route.abort());
      await p.selectOption('[data-picker=year]', String(ANNEE - 1));
      await p.waitForTimeout(600);
      const message = await p.evaluate(() => {
        const el = document.querySelector('[data-picker-erreur]');
        return el && !el.hidden ? el.textContent.trim() : null;
      });
      verifier('E18', 'Navigation : échec du chargement → saison et listes précédentes conservées, message affiché',
        [avant, `Les Grands Prix ${ANNEE - 1} n’ont pas pu être chargés. Choix précédent conservé : réessayez dans un instant.`],
        [await etat(), message]);
      await p.close();
    }

    // --- E19 Agenda : bouton « Copier l'adresse » ------------------------------------
    if (partie('E19')) {
      const ctx = await navigateur.newContext({ permissions: ['clipboard-read', 'clipboard-write'] });
      const p = await ctx.newPage();
      await p.goto(BASE + `calendar.php?year=${ANNEE}`, { waitUntil: 'networkidle' });
      await p.click('.agenda summary');
      const adresse = await p.inputValue('.agenda input').catch(() => null);
      const bouton = p.locator('[data-copier]');
      let resultat = null;
      if (await bouton.count()) {
        await bouton.click();
        await p.waitForTimeout(200);
        resultat = [await p.evaluate(() => navigator.clipboard.readText()), (await bouton.textContent()).trim(),
          (await p.textContent('[data-copier-etat]')).trim()];
      }
      verifier('E19', 'Agenda : « Copier l\'adresse » copie l\'URL, le bouton et un message annoncé le confirment',
        [adresse, 'Adresse copiée', 'Adresse copiée dans le presse-papiers.'], resultat);
      await ctx.close();
    }

    // --- E20 Faits marquants : bouton « Réessayer » après un échec ------------------------
    if (partie('E20')) {
      const p = await navigateur.newPage();
      let appels = 0;
      await p.route('**/api/race_highlights.php*', (route) => (appels++ === 0
        ? route.fulfill({ status: 503, json: { data: null, error: 'OpenF1 indisponible' } })
        : route.continue()));
      await p.goto(BASE + `grandprix.php?meeting_key=${ANNEE * 100 + 8}`, { waitUntil: 'networkidle' });
      const bouton = p.locator('[data-highlights-reessayer]');
      const visible = await bouton.isVisible().catch(() => false);
      const grilleMasquee = !(await p.locator('.highlights-grid').isVisible());
      if (visible) await bouton.click();
      await p.waitForSelector('.highlights-grid:not([aria-busy]):not([hidden])', { timeout: 5000 }).catch(() => {});
      verifier('E20', 'Faits marquants : échec → emplacements gris masqués, « Réessayer » visible ; après clic, les 4 valeurs',
        [true, true, ['1:19.500', '335 km/h', '2,1 s', '12']],
        [grilleMasquee, visible, await p.$$eval('.hl-value', (v) => v.map((n) => n.textContent.trim()))]);
      await p.close();
    }

    // --- E21 Toucher : pas de délai de double-tap, surbrillance au toucher choisie ---------
    if (partie('E21')) {
      const ctx = await navigateur.newContext({ viewport: { width: 375, height: 800 }, isMobile: true, hasTouch: true });
      const p = await ctx.newPage();
      await p.goto(BASE + 'index.php');
      const r = await p.evaluate(() => {
        const lien = getComputedStyle(document.querySelector('.site-nav a'));
        const bouton = getComputedStyle(document.querySelector('.btn'));
        // Couleur attendue : 12 % de l'encre du thème, calculée par le navigateur
        const temoin = document.createElement('span');
        temoin.style.color = 'color-mix(in srgb, var(--ink) 12%, transparent)';
        document.body.append(temoin);
        const attendue = getComputedStyle(temoin).color;
        temoin.remove();
        return [lien.touchAction, bouton.touchAction, lien.webkitTapHighlightColor === attendue];
      });
      verifier('E21', 'Liens et boutons : touch-action manipulation, surbrillance au toucher définie', ['manipulation', 'manipulation', true], r);
      await ctx.close();
    }

    // --- E11 Page session : onglet → autre adresse, retour, rechargement ; détail ; couleurs ---
    if (partie('E11')) {
      const resultats = [];
      for (const colorScheme of ['light', 'dark']) {
        const p = await navigateur.newPage({ colorScheme });
        await p.goto(BASE + `grandprix.php?meeting_key=${ANNEE * 100 + 8}`, { waitUntil: 'networkidle' });
        const h2 = () => p.textContent('#titre-session');
        const vues = [await h2()];
        await p.click('.session-tabs a:has-text("Qualifications")');
        vues.push(await h2());
        await p.reload();
        vues.push(await h2());
        await p.goBack({ waitUntil: 'networkidle' });
        vues.push(await h2());
        // Détail du premier pilote au clavier
        const bouton = p.locator('.res-plus').first();
        await bouton.focus();
        await p.keyboard.press('Enter');
        const detail = [await bouton.getAttribute('aria-expanded'), await p.locator('.res-detail:visible').count()];
        // Barre d'écurie au moins 3:1 sur la surface ; une sur deux évidée (coéquipiers)
        const [contrasteMin, evidees] = await p.evaluate(() => {
          const lum = (c) => { const [r, g, b] = c.match(/\d+/g).slice(0, 3).map(Number).map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
          const fond = lum(getComputedStyle(document.querySelector('.res-table')).backgroundColor);
          return [Math.min(...[...document.querySelectorAll('.team-bar')].map((b) => {
            const l = lum(getComputedStyle(b).borderTopColor);
            return (Math.max(l, fond) + 0.05) / (Math.min(l, fond) + 0.05);
          })), document.querySelectorAll('.team-bar--2').length];
        });
        resultats.push([vues, detail, contrasteMin >= 3, evidees]);
        await p.close();
      }
      const attendu = [['Course', 'Qualifications', 'Qualifications', 'Course'], ['true', 1], true, 10];
      verifier('E11', 'Page session : onglets, rechargement et retour gardent la session ; détail au clavier ; couleurs ≥ 3:1',
        [attendu, attendu], resultats);
    }

    // --- E27 Page session : 1re ligne à 480 px au plus, en-têtes collants, tableau dans l'écran ---
    if (partie('E27')) {
      const defauts = [];
      for (const [width, height] of [[1440, 900], [768, 1024], [390, 844]]) {
        const p = await navigateur.newPage({ viewport: { width, height } });
        for (const s of [84, 83, 80]) {
          await p.goto(BASE + `grandprix.php?meeting_key=${ANNEE * 100 + 8}&session=${ANNEE * 1000 + s}`, { waitUntil: 'networkidle' });
          const r = await p.evaluate(() => {
            const lignes = document.querySelectorAll('.res-table tbody tr:not([hidden])');
            const haut = lignes[0].getBoundingClientRect().top;
            const table = document.querySelector('.res-table').getBoundingClientRect();
            const cadre = document.querySelector('.session-view').getBoundingClientRect();
            lignes[14].scrollIntoView();
            return { haut: Math.round(haut), deborde: Math.round(table.right - cadre.right),
              entete: Math.round(document.querySelector('.res-table thead').getBoundingClientRect().top) };
          });
          if (r.haut > 480 || r.deborde > 0 || r.entete !== 0) defauts.push([width, s, r]);
        }
        await p.close();
      }
      verifier('E27', 'Page session (1440, 768, 390 px ; course, qualif., essais) : 1re ligne ≤ 480 px, en-têtes collants, rien de coupé', [], defauts);
    }

    // --- E28 Autres pages : donnée principale haute, rien de coupé, en-têtes collants --------
    if (partie('E28')) {
      const defauts = [];
      const pages = ['index.php', `calendar.php?year=${ANNEE}`, `championship.php?year=${ANNEE}`, `drivers.php?year=${ANNEE}`,
        `driver.php?year=${ANNEE}&number=12`, `team.php?year=${ANNEE}&nom=${encodeURIComponent('Écurie 1')}`];
      for (const [width, height] of [[1440, 900], [1030, 800], [768, 1024], [390, 844], [320, 800]]) {
        const p = await navigateur.newPage({ viewport: { width, height } });
        for (const page of pages) {
          await p.goto(BASE + page, { waitUntil: 'networkidle' });
          const r = await p.evaluate(() => {
            const ligne = document.querySelector('.res-table tbody tr, .calendar-row');
            const haut = Math.round(ligne.getBoundingClientRect().top);
            const larg = document.documentElement.clientWidth;
            const coupes = [...document.querySelectorAll('main table')].filter((t) => !t.closest('.table-scroll')
              && t.getBoundingClientRect().right > larg - 8).length;
            const lignes = document.querySelectorAll('.res-table:first-of-type tbody tr');
            let entete = 0;
            if (lignes.length > 15) { lignes[12].scrollIntoView(); entete = Math.round(lignes[12].closest('table').tHead.getBoundingClientRect().top); }
            return { haut, coupes, entete, page: document.documentElement.scrollWidth - larg };
          });
          if ((r.haut > 480 && width > 320) || r.coupes || r.entete || r.page > 0) defauts.push([width, page, r]);
        }
        await p.close();
      }
      verifier('E28', 'Accueil, calendrier, championnat, pilotes, fiches (1440 à 390 px) : 1re ligne ≤ 480 px, en-têtes collants, rien de coupé', [], defauts);
    }

    // --- E12 Faits marquants : chargés en asynchrone, emplacements gris remplacés ------
    if (partie('E12')) {
      const p = await navigateur.newPage();
      await p.goto(BASE + `grandprix.php?meeting_key=${ANNEE * 100 + 8}`, { waitUntil: 'networkidle' });
      await p.waitForSelector('.highlights-grid:not([aria-busy])', { timeout: 10000 }).catch(() => {});
      const etat = await p.evaluate(() => ({
        valeurs: [...document.querySelectorAll('.hl-value')].map((n) => n.textContent.trim()),
        gris: document.querySelectorAll('.highlights .skeleton').length,
        couleurs: [...document.querySelectorAll('.hl-driver')].every((n) => n.style.getPropertyValue('--team') !== ''),
      }));
      verifier('E12', 'Faits marquants : 4 valeurs affichées, plus d\'emplacement gris, pilotes colorés',
        { valeurs: ['1:19.500', '335 km/h', '2,1 s', '12'], gris: 0, couleurs: true }, etat);
      await p.close();
    }

    // --- E29 Cache vide : page d'attente immédiate, puis page complète à la même adresse ---
    if (partie('E29')) {
      const ctrl = (nom, v) => (v === null ? fs.rmSync(path.join(env.MOCK_CTRL, nom), { force: true }) : fs.writeFileSync(path.join(env.MOCK_CTRL, nom), v));
      const p = await navigateur.newPage({ viewport: { width: 1280, height: 800 } });
      const erreurs = [];
      p.on('pageerror', (e) => erreurs.push(e.message));
      ctrl('delay_ms', '300');
      vider();
      const adresse = BASE + `championship.php?year=${ANNEE}#evolution`;
      const debut = Date.now();
      await p.goto(adresse, { waitUntil: 'commit' });
      await p.waitForSelector('[data-attente-etat]', { timeout: 5000 });
      const delai = Date.now() - debut;
      const h1 = await p.textContent('h1');
      await p.waitForSelector('[data-evo-graphique]', { timeout: 15000 });
      await p.waitForLoadState('load');
      await p.waitForTimeout(300);
      const fin = await p.evaluate(() => ({ attente: document.querySelectorAll('[data-attente]').length, titre: document.title.includes('Championnat'), url: location.href,
        ancre: Math.abs(document.getElementById('evolution').getBoundingClientRect().top) < innerHeight, h1: document.querySelectorAll('h1').length }));
      const theme = () => p.evaluate(() => document.documentElement.dataset.theme || 'systeme');
      const avant = await theme();
      await p.click('[data-theme-toggle]');
      const bascule = (await theme()) !== avant;
      verifier('E29', 'Cache vide : page d\'attente en moins de 400 ms, puis page complète, scripts actifs, ancre suivie',
        { rapide: true, h1: `Championnat ${ANNEE}`, attente: 0, titre: true, url: adresse, ancre: true, nb: 1, bascule: true, erreurs: [] },
        { rapide: delai < 400 || delai, h1, attente: fin.attente, titre: fin.titre, url: fin.url, ancre: fin.ancre, nb: fin.h1, bascule, erreurs });

      // OpenF1 en panne : message et « Réessayer » du serveur ; connexion coupée : ceux de la page d'attente
      vider(); ctrl('down', '');
      await p.goto(BASE + 'championship.php');
      await p.waitForSelector('[data-attente]', { state: 'detached', timeout: 15000 });
      const panne = await p.locator('main a:visible', { hasText: 'Réessayer' }).count();
      ctrl('down', null); vider();
      await p.route('**/championship.php', (r) => (r.request().headers()['x-f1-complet'] ? r.abort() : r.continue()));
      await p.goto(BASE + 'championship.php');
      await p.waitForSelector('[data-attente-erreur] a', { state: 'visible', timeout: 5000 });
      const coupure = [await p.textContent('[data-attente-etat]'), await p.isVisible('[data-attente-lignes]')];
      // Sans JavaScript : la page se recharge complète
      const sansJs = await navigateur.newContext({ javaScriptEnabled: false });
      const q = await sansJs.newPage();
      vider();
      await q.goto(BASE + `calendar.php?year=${ANNEE}`);
      await q.waitForURL('**complet=1**', { timeout: 10000 });
      const js = [await q.locator('[data-attente]').count(), (await q.textContent('h1')).trim()];
      verifier('E29b', 'Cache vide : panne → « Réessayer » ; connexion coupée → message ; sans JavaScript → page complète',
        { panne: 1, coupure: ['Le chargement a échoué.', false], js: [0, `Calendrier ${ANNEE}`] }, { panne, coupure, js });
      ctrl('delay_ms', null);
      await sansJs.close(); await p.close(); await remplir();
    }

    // --- E10 Lien d'évitement visible au clavier -------------------------------------
    if (partie('E10')) {
      const p = await navigateur.newPage();
      await p.goto(BASE + 'index.php');
      await p.keyboard.press('Tab');
      const lien = await p.evaluate(() => { const a = document.activeElement; const r = a.getBoundingClientRect(); return [a.getAttribute('href'), r.width > 40]; });
      verifier('E10', '1re tabulation : lien « Aller au contenu » visible', ['#contenu', true], lien);
      await p.close();
    }
  } finally {
    await navigateur.close();
    serveurs.forEach((s) => s.kill());
    fs.rmSync(env.MOCK_CTRL, { recursive: true, force: true });
    fs.rmSync(path.dirname(env.F1_CACHE_DIR), { recursive: true, force: true });
  }

  console.log(`\n${total} tests, ${echecs} échec(s)`);
  process.exit(echecs ? 1 : 0);
})();

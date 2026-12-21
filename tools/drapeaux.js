// Drapeaux du site générés depuis flag-icons (licence MIT, dépendance de développement).
//   npm install && node tools/drapeaux.js
// Pour chaque pays de DRAPEAUX_PAYS (lib/text.php) : flags/4x3/<iso>.svg rendu par Chromium
// (Playwright) à 56 × 42 px (2 × l'affichage le plus grand, 28 × 21), encodé en WebP
// qualité 90, écrit dans img/drapeaux/<iso>.webp. Le SVG d'origine n'est pas servi :
// certains pèsent 80 Ko (armoiries de l'Espagne, du Mexique) contre 1 Ko en WebP.
// Copie aussi la licence MIT de flag-icons (img/drapeaux/LICENSE-flag-icons.txt).

const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const RACINE = path.join(__dirname, '..');
const SOURCE = path.join(RACINE, 'node_modules', 'flag-icons');
const CIBLE = path.join(RACINE, 'img', 'drapeaux');
const [LARGEUR, HAUTEUR] = [56, 42];

if (!fs.existsSync(SOURCE)) {
  console.error('flag-icons absent : lancez « npm install » à la racine du projet.');
  process.exit(1);
}

// Codes ISO à 2 lettres utilisés par le site (lus dans lib/text.php : une seule liste)
const codes = JSON.parse(execFileSync('php', ['-r',
  'require "lib/text.php"; echo json_encode(array_values(array_unique(DRAPEAUX_PAYS)));'], { cwd: RACINE }));

(async () => {
  const navigateur = await chromium.launch();
  const page = await navigateur.newPage();
  await page.setContent('<canvas></canvas>');
  let ecrits = 0;
  for (const iso of codes) {
    if (!/^[a-z]{2}$/.test(iso)) continue;
    const svg = path.join(SOURCE, 'flags', '4x3', `${iso}.svg`);
    if (!fs.existsSync(svg)) { console.error(`${iso} : absent de flag-icons`); continue; }
    const source = 'data:image/svg+xml;base64,' + fs.readFileSync(svg).toString('base64');
    const webp = await page.evaluate(async ([src, l, h]) => {
      const img = new Image();
      img.src = src;
      await img.decode();
      const c = document.querySelector('canvas');
      c.width = l;
      c.height = h;
      c.getContext('2d').drawImage(img, 0, 0, l, h);
      return c.toDataURL('image/webp', 0.9);
    }, [source, LARGEUR, HAUTEUR]);
    const fichier = path.join(CIBLE, `${iso}.webp`);
    fs.writeFileSync(fichier, Buffer.from(webp.split(',')[1], 'base64'));
    console.log(`${iso}  ${(fs.statSync(fichier).size / 1024).toFixed(1)} Ko`);
    ecrits++;
  }
  await navigateur.close();
  fs.copyFileSync(path.join(SOURCE, 'LICENSE'), path.join(CIBLE, 'LICENSE-flag-icons.txt'));
  console.log(`${ecrits} drapeau(x) écrit(s), licence copiée.`);
})();

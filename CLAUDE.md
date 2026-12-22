# CLAUDE.md — F1 Tracker

Fichier d'instructions pour Claude. À placer à la racine du projet.

---

## Présentation du projet

**F1 Tracker** est un projet personnel en PHP/JS qui permet d'afficher le calendrier des courses de Formule 1, le détail des week-ends de Grand Prix et un live timing en temps réel. Il est inspiré du F1 Live Timing officiel, mais n'a aucun lien avec Formula 1, la FIA, les équipes ou les pilotes.

---

## Structure du projet

```
F1_Tracker/
├── index.php           # Accueil : podium et pneus de la dernière course, prochain Grand Prix, saison
├── grandprix.php       # Page session d'un GP (?meeting_key=, ?session=) : onglets, résultats, pneus, horaires
├── calendar.php        # Calendrier des courses
├── calendar_year.php   # Vue calendrier par saison
├── championship.php    # Championnats pilotes et constructeurs (?year=, ?apres=meeting_key)
├── drivers.php         # Pilotes et écuries d'une saison (?year=), liens vers les fiches pilote et écurie
├── team.php            # Fiche écurie : saison, pilotes, GP par GP, dernières actualités (?year=, ?nom=)
├── driver.php          # Fiche pilote : saison d'un pilote (?year=, ?number=)
├── livetiming.php      # Page live timing (hors menu et hors accueil, adresse conservée)
├── credits.php         # Crédits
├── DESIGN.md           # Règles d'interface (référence pour tout changement visuel)
├── style.css           # Feuille de style globale, tokens compris
├── includes/
│   ├── header.php      # En-tête commun à toutes les pages
│   ├── attente.php     # Page d'attente envoyée tout de suite quand le cache est vide
│   └── footer.php      # Pied de page commun
├── api/                # Endpoints JSON internes (backend consommé par le JS)
│   ├── years.php             # Saisons disponibles
│   ├── meetings.php          # ?year= — GP d'une saison
│   ├── meeting.php           # ?meeting_key= — détail d'un GP + sessions
│   ├── livetiming_focus.php  # ?year= (optionnel) — session focus + statut
│   ├── livetiming_status.php # ?session_key= — météo, état piste, tours (+ stale_since)
│   ├── livetiming_classification.php # ?session_key=&demo= — classement (mode démo uniquement)
│   ├── race_highlights.php   # ?session_key= — faits marquants d'une course terminée
│   └── agenda.php            # ?meeting_key= | ?year=[&type=courses] — export iCalendar (.ics), seule réponse non JSON
├── lib/
│   ├── openf1.php      # ← Tous les appels à l'API F1 (OpenF1) + services métier (f1_get_*)
│   ├── news.php        # Actualités des écuries (flux RSS Google Actualités, cache 1 h) — seule source hors OpenF1
│   ├── cache.php       # Cache fichier des réponses OpenF1 (durées par type + stale-while-revalidate)
│   ├── api.php         # api_response() (JSON { data, error } + en-têtes) et validation des paramètres GET
│   ├── simulation.php  # Simulateur OpenF1 du mode démo (?demo=… + valeurs forcées : piste, temp_piste, temp_air, humidite, vent, tour ; classement fictif)
│   ├── datetime.php    # Helpers dates et heures
│   └── text.php        # Helpers texte / formatage, drapeaux, plans de circuit, icônes SVG (icon())
├── script/
│   ├── theme.js          # Thème clair/sombre (chargé dans le <head> via header.php, avant l'affichage)
│   ├── script.js         # Zoom image circuit : <dialog> natif (chargé globalement via footer.php)
│   ├── countdown.js      # Compte à rebours live timing (chargé par livetiming.php)
│   ├── livetiming.js     # Polling météo / état piste / tours + bouton « Actualiser » (livetiming.php)
│   ├── classement.js     # Classement de démo : rendu, détails dépliables, pulsation (livetiming.php)
│   ├── team-colours.js   # Couleurs d'écuries ajustées au thème (≥ 3:1) — toutes les pages avec des pilotes ou des écuries
│   ├── attente.js        # Page d'attente (cache vide) : demande la page complète et l'affiche à la place
│   ├── results.js        # Détail d'un pilote à la demande dans le tableau d'une course (grandprix.php)
│   ├── highlights.js     # Faits marquants d'une course, chargés en asynchrone, « Réessayer » en cas d'échec (grandprix.php)
│   ├── copier.js         # Bouton « Copier l'adresse » de l'abonnement à l'agenda (calendar.php)
│   ├── championship-chart.js # Graphique d'évolution du championnat : choix des pilotes, survol, clavier (championship.php)
│   └── session-picker.js # Navigation saison > Grand Prix > session (livetiming.php, hors démo)
├── tests/              # Tests (unitaires, HTTP, navigateur, contrastes, données réelles) — cf. tests/README.md
├── package.json        # Dépendances de développement : axe-core (tests), flag-icons (drapeaux) — bloqué côté web, comme node_modules/
├── cache/              # Créé à l'exécution par lib/cache.php — ignoré par git, bloqué côté web
├── tools/              # Ligne de commande uniquement, bloqué côté web
│   ├── prechauffer.php      # Remplit le cache à l'avance (tâche planifiée facultative, toutes les heures)
│   ├── tracer-circuits.php  # Génère les plans img/circuits/*.svg depuis OpenF1 (f1_get_circuit_trace + circuit_svg)
│   ├── drapeaux.js          # Génère img/drapeaux/*.webp depuis flag-icons (Node + Playwright)
│   └── verifier-tokens.php  # Couleurs en dur et variables CSS inconnues : à lancer avant chaque commit d'interface
├── fonts/              # Police Archivo variable auto-hébergée, axes limités à l'usage du site (+ licence OFL)
└── img/                # Images statiques
    ├── circuits/       # Plans de circuit SVG générés depuis OpenF1 (1080 × 608), nommés d'après le slug du circuit
    ├── drapeaux/       # Drapeaux flag-icons en WebP 4:3 (56 × 42) + licence MIT (LICENSE-flag-icons.txt)
    └── favicon/        # Favicons + site.webmanifest (liés dans includes/header.php)
```

---

## Stack technique

- **Back-end :** PHP (pas de framework)
- **Front-end :** HTML, CSS vanilla, JavaScript vanilla
- **API :** OpenF1 (via `lib/openf1.php`)
- **Pas de base de données** — toutes les données viennent de l'API

---

## Conventions de code

- Les appels API sont **exclusivement** centralisés dans `lib/openf1.php`. Ne jamais appeler l'API directement depuis une page PHP ou un script JS.
- **Séparation back / front** : la logique métier (appels OpenF1 + calculs) est écrite une seule fois, sous forme de services `f1_get_*()` dans `lib/openf1.php`. Les pages PHP (rendu serveur) et les endpoints `api/*.php` (JSON) ne font qu'appeler ces services ; les pages ne gardent que le formatage d'affichage.
- Les endpoints `api/` valident leurs paramètres, appellent un service puis répondent via `api_response()` (`{ "data": ..., "error": null|"message" }`, clés en `snake_case`, dates en ISO 8601). Le JS ne parle qu'à `api/`, jamais à OpenF1. Seule exception au JSON : `api/agenda.php` (iCalendar, erreurs en texte simple).
- **Mode démo** : `livetiming.php` et ses endpoints acceptent `?demo=1|live|upcoming|finished`. `f1_set_demo_phase()` fait alors répondre `openf1_get()` par le simulateur `lib/simulation.php` (mêmes champs qu'OpenF1, aucun appel réseau, données fictives). Toute nouvelle donnée live (positions, pilotes…) doit avoir son équivalent simulé dans `demo_openf1_get()`, et le JS doit propager le paramètre `demo` à `api/`.
- Les fichiers de `lib/` sont inclus avec `require_once` (`lib/openf1.php` inclut déjà `datetime.php` et `text.php`).
- Les fonctions utilitaires de date/heure vont dans `lib/datetime.php`, celles de texte dans `lib/text.php`.
- Le HTML commun (header, footer) est inclus via `includes/`. Toute nouvelle page doit inclure ces deux fichiers.
- Le CSS global est dans `style.css` à la racine. **Toutes les couleurs passent par des jetons** (voir « Choix techniques ») : aucune couleur codée en dur hors des blocs de thème. Icônes : helper `icon()` de `lib/text.php` (SVG inline, trait 1,5).
- Pas de CSS inline (`style=""`, `<style>`) ni de JS inline (`onclick=""`, `<script>…</script>`) : la CSP du `.htaccess` les bloque. Toute ressource externe (CDN, police…) doit être ajoutée explicitement à la CSP.
- Les scripts JS sont dans `script/`. Chaque fichier a une responsabilité unique. Les scripts globaux sont chargés via `footer.php`, les scripts spécifiques à une page sont inclus directement dans cette page.
- Le code est rédigé **en français** (commentaires, noms de variables, messages utilisateur).

---

## Fonctionnalités

| Fonctionnalité | État |
|---|---|
| Sélection de saison | ✅ Terminé |
| Calendrier des GP (mise à jour automatique après chaque course) | ✅ Terminé |
| Détail d'un week-end (sessions, horaires) | ✅ Terminé |
| Résultats des sessions terminées (essais, qualifications, sprint, course) | ✅ Terminé |
| Pneus et arrêts d'une course (ruban par pilote), grille de départ, places gagnées | ✅ Terminé |
| Podium de la dernière course sur l'accueil | ✅ Terminé |
| Championnats pilotes et constructeurs (après chaque Grand Prix, depuis 2023) | ✅ Terminé |
| Évolution du championnat (graphique des points manche par manche, pilotes au choix) | ✅ Terminé |
| Ajout à l'agenda (.ics par Grand Prix, abonnement à la saison) | ✅ Terminé |
| Faits marquants d'une course (meilleur tour, vitesse de pointe, arrêt le plus rapide, dépassements) | ✅ Terminé |
| Fiche pilote (bilan de saison, résultats Grand Prix par Grand Prix, depuis 2023) | ✅ Terminé |
| Pilotes et écuries (tous les pilotes d'une saison par écurie, onglet « Pilotes et écuries ») | ✅ Terminé |
| Fiche écurie (bilan, pilotes, GP par GP, dernières actualités) | ✅ Terminé |
| Live timing — compte à rebours | ✅ Terminé |
| Live timing — météo | ✅ Terminé |
| Live timing — état de piste | ✅ Terminé |
| Thème clair / sombre (système par défaut, choix mémorisé) | ✅ Terminé |
| Cache OpenF1 + données de secours datées | ✅ Terminé |
| Navigation saison > Grand Prix > session (live timing) | ✅ Terminé |
| Classement (position, pilote, écart, pneu + détails) | 🟡 Mode démo uniquement (données fictives) |
| Pulsation sur changement (positions, meilleur tour, arrêts, météo) | 🟡 Testée en démo |
| Ergonomie mobile (onglets en bas, cibles 44 px, actions à portée de pouce) | ✅ Terminé |
| Grands Prix / sessions annulés (is_cancelled) | ✅ Terminé |
| Tests automatisés (unitaires, HTTP, navigateur, contrastes, données réelles) | ✅ Terminé |
| Live timing réel (classement avec données OpenF1 en direct) | ⏸️ Mis de côté |
| Suivi en live — mini carte & positions voitures | 🔲 À faire |
| Suivi en live — suivi d'un pilote précis | 🔲 À faire (la fiche pilote couvre les résultats passés) |

---

## Choix techniques

### Thème clair / sombre
- Jetons dans `style.css` : `:root` (clair, par défaut), `@media (prefers-color-scheme: dark) :root:not([data-theme="light"])` et `:root[data-theme="dark"]` (mêmes valeurs sombres, à garder synchronisées).
- Rôles : `--page`, `--surface`, `--sunken`, `--line`, `--line-strong`, `--control-border` (bord des champs, ≥ 3:1) ; texte `--ink`, `--ink-2`, `--ink-3` ; action `--action` / `--on-action` (encre, jamais de rouge) ; `--gain-text`, `--loss-text` (places gagnées, perdues) ; drapeaux `--flag-*` + `--on-flag`, `--on-flag-yellow` ; pneus `--tyre-*`, `--on-tyre-*` (lettre), `--tyre-line` (contour) ; `--map-bg` (plans de circuit, toujours clair) ; `--pulse`, `--pulse-best` ; `--overlay`, `--shadow-float`. Espacements `--e-*`, tailles `--t-*`, chasse étroite `--narrow` : voir DESIGN.md, section 2.
- `script/theme.js` met aussi à jour les `<meta name="theme-color">` (barre du navigateur mobile) quand un thème est forcé, en reprenant la valeur de la balise du thème choisi.
- `script/theme.js` est chargé de façon synchrone dans le `<head>` : il pose `data-theme` depuis `localStorage` (`f1-theme`) avant l'affichage (pas de flash, pas de script en ligne). Choisir le thème du système efface le choix mémorisé.
- Contraste WCAG AA vérifié dans les deux thèmes (texte 4,5:1, éléments graphiques 3:1). Les couleurs d'écuries viennent des données : `script/team-colours.js` (et `script/classement.js` en démo) les ajuste au thème actif jusqu'à 3:1.

### Cache OpenF1 (`lib/cache.php`)
- `openf1_get()` passe par `cache_remember()` : un fichier `.php` par URL dans `cache/openf1/`, qui commence par la garde `<?php exit; ?>` puis contient le JSON (`fetched_at`, `ttl`, `failed_at`, `data`). Même sous nginx (qui ignore `.htaccess`), une requête directe ne renvoie rien. Le mode démo ne passe pas par le cache.
- Durées de vie : 30 j pour ce qui est terminé depuis plus de 6 h, 12 h pour la liste des saisons, 1 h pour un calendrier avec des dates à venir, 15 s pour les données d'une session en cours (météo, direction de course, positions, tours…), 5 min pour une réponse vide.
- Stale-while-revalidate : une copie périmée est servie tout de suite, puis rafraîchie après l'envoi de la réponse (`fastcgi_finish_request()` / `litespeed_finish_request()`). Ailleurs (mod_php, serveur intégré), la page est gardée en mémoire et envoyée avec `Content-Length` + `Connection: close` avant le rafraîchissement. Verrou `flock` par URL.
- Pas de copie : appel synchrone avec un délai de 3 s (8 s en arrière-plan). Échec du rafraîchissement : la page affiche « données du JJ/MM à HH:MM » (`cache_degraded_since()`), l'API renvoie `stale_since`. Les pages chargent donc leurs données **avant** d'inclure `includes/header.php`.
- **Page d'attente** : cache vide, une page s'affiche avant ses données (titre, navigation, emplacements gris), en 0,1 s environ. Chaque page appelle `page_attente($titre, $navSection)` juste avant de charger ses données ; au premier appel réseau sans copie, `cache_signaler_absence()` envoie `includes/attente.php` et arrête la requête. `script/attente.js` redemande la même adresse avec l'en-tête `X-F1-Complet` et affiche la réponse (`document.write`, adresse inchangée) ; sans JavaScript, rechargement avec `?complet=1`. `api/` n'est pas concerné. Toute nouvelle page doit appeler `page_attente()` ; `curl` sur une page à cache vide doit envoyer `X-F1-Complet: 1`.
- `tools/prechauffer.php` (facultatif) : prépare la saison affichée par défaut, un appel toutes les 2,5 s (`OPENF1_PAUSE_MS`, limite de requêtes d'OpenF1). Premier passage : environ 5 minutes. Muet sauf échec.
- `openf1_prefetch()` : cache vide, met en cache jusqu'à 4 URL en parallèle (extension curl ; sans elle, appels à la suite). Une URL restée sans réponse échoue aussitôt dans `openf1_get()`, pour ne pas attendre deux fois.
- Les URL doivent être stables pour être cachables (ex. `race_control` : `date>=` arrondi aux 5 minutes).
- `cache/` est dans `.gitignore`, bloqué par le `.htaccess` racine (+ `.htaccess` « deny » créé avec le dossier) et protégé par la garde PHP de chaque fichier.
- OpenF1 répond **404 `{"detail":"No results found."}`** quand un filtre ne trouve rien (et pour une route inconnue) : `openf1_fetch()` le traite comme une liste vide. Les autres erreurs (5xx, délai dépassé) restent des pannes.
- Variables d'environnement facultatives (aucune clé) : `F1_OPENF1_BASE_URL` (autre URL d'API, ex. fausse API des tests), `F1_NEWS_BASE_URL` (autre source d'actualités, ex. fausse API des tests), `F1_CACHE_DIR` (autre dossier de cache), `https_proxy` (proxy sortant, que `file_get_contents` n'utilise pas tout seul).

### Grands Prix et sessions annulés
- OpenF1 signale `is_cancelled` sur le meeting et sur ses sessions. `f1_get_meetings()` le renvoie (meeting annulé, ou toutes ses sessions annulées).
- `f1_get_season_overview()` : état `cancelled`, `round = null` (non numéroté, absent de la bande de saison, jamais « prochain »).
- `f1_get_meeting()` : `is_cancelled` sur le meeting et sur chaque session. La page affiche un avis et « Annulée » sur chaque session. La navigation en cascade les montre sans permettre de les choisir, et `pick_focus_session()` les ignore.

### Résultats d'un Grand Prix
- Service `f1_get_meeting_results()` : `session_result?meeting_key=` et `drivers?meeting_key=` (2 appels pour tout le week-end), uniquement pour les sessions terminées et non annulées. Durée de vie imposée par le service : 30 j si le week-end est fini depuis plus de 6 h, sinon 10 min (résultats encore provisoires) — `openf1_get($chemin, $ttl)`.
- Trois formes : course et sprint (temps du vainqueur, écarts, « +1 tour », points), qualifications (Q1/Q2/Q3), essais (meilleur tour, écart). Non classés en fin de tableau : « Abandon », « Non partant », « Disqualifié », « Non classé » (aucune cause fournie), par `format_result_status()`.
- Affichage : une session à la fois, choisie par des onglets qui sont de vrais liens (`?session=<session_key>` ; à défaut la dernière terminée, sinon la prochaine). Tableau `.res-table` à en-têtes collants, noms par `driver_name_html()`. Formatage : `format_lap_time()`, `format_race_duration()`, `format_gap()` (`lib/datetime.php`), `format_points()` (`lib/text.php`).
- Grille et pneus : `f1_get_race_strategy()` (`starting_grid`, `stints`) ; `stints_merge()` (pure) réunit les relais d'un même train. Ruban SVG rendu côté serveur par `stint_ribbon_svg()`, équivalent texte `stints_text()`, légende `tyre_legend_html()`. Leur échec laisse le tableau affiché, avec un message.
- Noms français : `session_name_fr()`, `country_name_fr()`, `meeting_name_fr()` (`lib/text.php`) à l'affichage ; les services donnent aussi `meeting_label` et `session_label` au JS. La logique et les adresses gardent les noms d'OpenF1.
- Couleurs d'écuries : attribut `data-team-colour`, appliqué par `script/team-colours.js` (pas de style en ligne, CSP).

### Accueil (`index.php`)
- Service `f1_get_last_race($saison)` : trois premiers et pneus de la dernière course terminée (celle de la saison précédente avant la première manche). `season_strip_html()` : bande de saison numérotée et légendée, partagée avec le calendrier.

### Faits marquants d'une course
- `race_highlights_compute()` (fonction pure) sur `laps`, `pit` et `overtakes` d'une session de course : meilleur tour, vitesse maximale au piège à vitesse (`st_speed`), arrêt le plus court, total des dépassements et pilote qui en a fait le plus. Arrêt : `stop_duration` (temps à l'arrêt, ≥ 1,5 s pour écarter les valeurs aberrantes) quand il existe, sinon `pit_duration` (temps dans la voie des stands) hors 1er tour (rentrées sous drapeau rouge).
- `f1_get_race_highlights()` ajoute nom, acronyme, écurie et couleur des pilotes cités ; `null` si la session n'est pas une course terminée. Cache : 30 j une fois la course finie depuis plus de 6 h, sinon 10 min.
- Les tours pèsent plusieurs centaines de Ko : chargement **asynchrone** par `script/highlights.js` (`api/race_highlights.php`), sous le tableau de la course principale. Quatre tuiles avec emplacements gris pendant le chargement ; message sans JavaScript.
- « Dépassements » : nombre fourni par OpenF1 (endpoint `overtakes`), changements de position compris.

### Fiche pilote (`driver.php`)
- Service `f1_get_driver_season($annee, $numero)` : un seul appel pour toute la saison grâce aux filtres OpenF1 (`session_result?driver_number=&meeting_key>=&meeting_key<=`), idem pour l'identité (`drivers?…`). Les numéros de Grand Prix d'une saison ne se suivent pas (essais de pré-saison numérotés après) : les lignes sont refiltrées sur les sessions de la saison. Place au championnat : `f1_get_championship()` (même cache). Cache : 30 j si la saison est terminée, sinon 1 h.
- Bilan : place et points au championnat, victoires, podiums, pole positions, courses, abandons, et meilleur résultat s'il n'a pas gagné (`.bilan`, sans cartes). Tableau Grand Prix par Grand Prix : qualification, sprint (colonne seulement s'il y en a eu), course, points du week-end ; « Absent » si le pilote n'a pas participé. En mobile : toutes les colonnes, sans les drapeaux. Abandon classé : « 18, abandon ».
- Grand numéro du pilote à la couleur de son écurie (texte de grande taille : 3:1 suffit en AA).
- Accès : page des pilotes (onglet « Pilotes »), et chaque pilote des tableaux du championnat et des résultats d'un Grand Prix (depuis 2023) : lien vers sa fiche (cellule entière, 44 px). Onglet actif : « Pilotes » ; lien retour vers la liste de la saison.

### Pilotes et écuries (`drivers.php`)
- Service `f1_get_drivers_list($annee)` : réutilise `f1_get_championship()` (même cache, aucun appel en plus). Avant la première course d'une saison : engagés du dernier week-end disputé (essais), sans classement. `drivers_by_team()` (fonction pure) : écuries dans l'ordre des constructeurs, pilotes dans l'ordre du championnat ; un pilote ayant changé d'écurie apparaît dans la dernière.
- Affichage : un seul tableau, un groupe de lignes (`<tbody>`) par écurie : **nom = lien vers sa fiche** (`team.php?year=&nom=`), place, points, puis une ligne par pilote (grand numéro à la couleur de l'écurie, nom lié à sa fiche, place, points). Choix de la saison (formulaire GET). Pas de photos : celles d'OpenF1 sont des assets officiels.

### Fiche écurie (`team.php`)
- Service `f1_get_team_season($annee, $nom)` (nom OpenF1 exact) : l'écurie dans `f1_get_drivers_list()`, puis `f1_get_driver_season()` de chacun de ses pilotes (mêmes caches) ; `team_season_compute()` (pure) cumule le bilan (victoires, podiums, poles, abandons, GP disputés) et donne, Grand Prix par Grand Prix, le meilleur résultat en course de l'écurie (et le pilote) et les points du week-end (sprint compris) ; « Absente » si aucun de ses pilotes n'y était. Vérifié sur les vraies données : Σ points des GP = total constructeurs.
- Page : en-tête à la couleur de l'écurie, bilan (comme la fiche pilote), pilotes (même tableau que `drivers.php`), tableau Grand Prix par Grand Prix, « Dernières actualités ». 400 sans nom, 404 si l'écurie n'existe pas cette saison. Onglet actif : « Pilotes et écuries ».
- **Actualités** (`lib/news.php`, seule source hors OpenF1, d'où un fichier à part) : flux RSS de Google Actualités en français, recherche `"<nom court>" F1 when:30d` (`team_news_query()`, pure : « Red Bull Racing » → `"Red Bull" F1`). `news_parse_rss()` (pure) : tri par date, suffixe « - Média » retiré, liens http(s) seulement (un `javascript:` est écarté), doublons retirés, lecture sans réseau (`LIBXML_NONET`). Seuls titre, média, date (`format_relative_fr()`) et lien sont affichés : aucun texte ni image d'article. Liens `target="_blank" rel="noopener noreferrer"`. Cache 1 h (propre, sans l'avis « OpenF1 ne répond pas ») ; copie périmée servie tout de suite et rafraîchie après la page ; flux en panne → dernière copie, nouvel essai 10 min plus tard, sinon message. Le serveur doit pouvoir joindre `news.google.com` (environnement cloud : hôte ajouté à la liste autorisée).

### Championnat (`championship.php`)
- Service `f1_get_championship($annee, $meetingKey)` : `championship_drivers` et `championship_teams` du Grand Prix choisi (par défaut le dernier couru ; s'il n'est pas encore publié, le précédent), plus `drivers?meeting_key=` pour les noms et couleurs. Les pilotes classés mais absents de ce week-end sont retrouvés par `drivers?driver_number=&meeting_key>=&meeting_key<=` (dernière apparition dans la saison). Cache : 30 j une fois le week-end fini depuis plus de 6 h, sinon 10 min.
- `championship_standings()` (fonction pure) : un week-end avec sprint a deux sessions ; le départ vient de la première, l'état actuel de la dernière. Les « points ce GP » comptent donc le sprint.
- Affichage : pilotes (7/12) et constructeurs (5/12) côte à côte, empilés sous 1024 px ; places gagnées ou perdues en flèche + nombre + texte pour les lecteurs d'écran ; points en fine barre `<progress>` proportionnelle au leader (gris, encre pour le leader, pas de style en ligne ; masquée jusqu'à 760 px) ; « Champion : … » quand la saison est terminée et que la dernière manche est affichée. Données OpenF1 disponibles depuis 2023.
- Navigation : onglet « Championnat » ; liens depuis le calendrier et depuis les résultats d'un Grand Prix (`?apres=`).

### Évolution du championnat (graphique, `championship.php#evolution`)
- Service `f1_get_championship_progression($annee, $meetingKey)` : **un seul appel** `championship_drivers?meeting_key>=&meeting_key<=` pour la saison, refiltré sur ses manches, jusqu'au Grand Prix affiché. `championship_progression_compute()` (fonction pure) : dernière séance du week-end (sprint compté), pilote absent → points repris, avant sa première course → `null` (la ligne commence plus tard). Séries rangées dans `serie` / `serie_positions` (la clé `points` reste le total). Cache : 30 j pour une saison finie ou une manche passée, sinon 10 min.
- Méthode du skill dataviz, « mise en avant + contexte » : plus de 8 séries ne prennent jamais 25 couleurs. Chaque pilote est une fine ligne grise (`--line-strong`) ; les pilotes choisis (5 premiers par défaut, **8 au plus**) prennent une couleur de la palette catégorielle validée (`--serie-1…8`, paliers clairs et sombres dans les blocs de thème ; validateur : tout passe, avertissement de contraste en clair pour 4 teintes → compensé par les acronymes au bout des lignes et le tableau). Pas de couleurs d'écuries (coéquipiers identiques, bleus indiscernables).
- La couleur suit le pilote, pas son rang : un emplacement reste attribué tant que le pilote est choisi ; un nouvel ajout prend le premier emplacement libre.
- Mode « Tout » (`?pilotes=tout`, lien « Tout ») : toutes les lignes à la même encre (`--ink-3`), jamais 25 couleurs. Étiquettes directes **sélectives** (`labels_select()`, pure) : un acronyme seulement là où il a la place, exactement au bout de sa ligne, dans l'ordre du classement ; les lignes groupées (bas du classement) s'identifient au survol. Survol / flèches haut-bas : la ligne visée passe en `--serie-1`, les autres s'estompent, son acronyme apparaît, l'infobulle montre ses voisins au classement de la manche. Cocher un pilote quitte « Tout ». En mode sélection, un trait de rappel (`.evo-leader`) relie un acronyme déplacé à sa ligne.
- `championship_chart_svg()` (`lib/text.php`) rend le SVG côté serveur (fonctionne sans JS : formulaire GET `pilotes[]`, liens « Les 5 premiers » / « Aucun ») ; `labels_layout()` (pure) écarte les acronymes de 14 px. `?pilotes=12,63` (ordre = emplacements) ; numéros inconnus ignorés.
- `script/championship-chart.js` : choix sans recharger, adresse mise à jour (`history.replaceState`), ligne verticale + points + infobulle (valeur en gras, puis pilote ; textes par `textContent`) au survol, au toucher et au clavier (flèches, Échap). Sur un élément SVG, `.hidden` ne marche pas : `toggleAttribute('hidden')`.
- Tableau des points manche par manche dans un `<details>` (vue sans graphique), dans une zone défilante focalisable (`.table-scroll`). Mobile : rangée de pilotes défilante (`position: relative` pour contenir les noms masqués, `min-inline-size: 0` sur le `fieldset`), graphique de 600 px min. défilant, ouvert sur la fin de saison.

### Ajout à l'agenda (`api/agenda.php`)
- Service `f1_get_agenda($annee, $meetingKey, $coursesSeules)` : sessions d'un Grand Prix ou de toute une saison (option « courses et sprints seulement »). Mise en forme par `ics_build_calendar()`, `ics_escape()` et `ics_fold()` (`lib/text.php`, RFC 5545 : CRLF, lignes ≤ 75 octets sans couper l'UTF-8).
- Heures en UTC : l'agenda les affiche dans le fuseau de l'utilisateur. UID stable par session (`session-<session_key>@f1-tracker`), donc un abonnement se met à jour sans doublon. Sessions annulées gardées avec `STATUS:CANCELLED` et « Annulée : » dans le titre. `REFRESH-INTERVAL` de 6 h, `TRANSP:TRANSPARENT`.
- Un Grand Prix : fichier en pièce jointe (bouton « Ajouter à mon agenda » sur sa page, s'il reste une session à venir). Une saison : flux d'abonnement (`webcal://` + adresse à coller dans Google Agenda), proposé dans un `<details>` sur le calendrier.
- `site_url()` (`lib/text.php`) construit les liens absolus ; l'hôte de la requête est validé (pas d'injection d'en-tête `Host`).

### Poids des pages et cache navigateur
- Drapeaux : **flag-icons** (licence MIT, citée dans les crédits, `img/drapeaux/LICENSE-flag-icons.txt`), version rectangulaire 4:3 pour des couleurs exactes. `node tools/drapeaux.js` (après `npm install`) rend chaque `flags/4x3/<iso>.svg` à 56 × 42 px avec Chromium et l'encode en WebP (0,3 à 1,4 Ko ; les SVG d'origine de l'Espagne et du Mexique pèsent 80 Ko). Pays : constante `DRAPEAUX_PAYS` (`lib/text.php`, code OpenF1 → ISO) ; nouveau pays = l'y ajouter puis relancer l'outil. Affichage 28 × 21 (24 × 18 en mobile dans le calendrier), coins arrondis, contour `--line` pour les drapeaux à fond blanc ; `width`/`height` déclarés en 4:3.
- Plans de circuit : **générés**, pas fournis (aucun asset officiel). `php tools/tracer-circuits.php [slug…]` prend, pour chaque circuit couru depuis 2023, le Grand Prix le plus récent (essais de pré-saison à défaut), le meilleur tour complet de la qualification (sinon d'une autre session) et ses positions GPS (`f1_get_circuit_trace()`), puis écrit `img/circuits/<slug>.svg` (`circuit_svg()`, `lib/text.php`). Les fichiers sont commités : rien n'est calculé à l'affichage. Nouveau circuit : relancer l'outil après sa première séance.
- `circuit_trace_compute()` (fonction pure) : trous de plus de 150 m entre deux positions brutes → tour rejeté (3 tours essayés par session) ; lissage sur 5 points ; rééchantillonnage tous les 6 m (`CIRCUIT_PAS`) ; limites des secteurs d'après `duration_sector_1/2`.
- `circuit_svg()` reprend le style des plans d'origine : piste noire de 28 px, ligne centrale par secteur (1 rouge `#e10600`, 2 bleu `#2ba7e0`, 3 jaune `#f5c400`), étiquette « SECTEUR n » en blanc, contour à la couleur du secteur (la couleur n'est jamais seule ; faute de place, deux étiquettes sur trois à Austin et Kuala Lumpur), damier à côté de la ligne de chronométrage. Placement automatique des étiquettes hors de la piste et sans chevauchement. Lettres en contours (`CIRCUIT_GLYPHES`, extraits d'Archivo 700 / 125 %) : un SVG en `<img>` ne charge pas de police. Simplification Ramer-Douglas-Peucker à 0,3 px (10 à 14 Ko par plan). Pas de numéros de virage, de zones DRS ni de piège à vitesse : OpenF1 ne les fournit pas (et le DRS n'existe plus depuis 2026).
- Orientation : `ROTATIONS` dans l'outil (degrés) ; angles calculés une fois en superposant chaque tracé aux anciens plans, pour garder l'orientation habituelle ; Madring : angle qui remplit le mieux le cadre. Un nouveau circuit sans angle garde l'orientation d'OpenF1.
- Plan de la page d'un GP : `fetchpriority="high"` tant qu'il n'y a pas de résultat, sinon `loading="lazy"` ; toujours `lazy` sur l'accueil, sous le podium.
- Police : `fonts/archivo-variable.woff2` limitée à graisse 400–700 et largeur 75–100 % (seules valeurs utilisées), 55 Ko. Pour une autre graisse ou largeur, régénérer depuis la police d'origine (Omnibus-Type/Archivo, licence OFL) avec `fontTools.varLib.instancer` et mettre à jour `@font-face`.
- CSS et JS toujours inclus via `asset('chemin')` (`lib/text.php`) : `?v=date de modification`. Le `.htaccess` les met en cache un an (`immutable`) ; sans version, `no-cache`. Images, police et icônes : 30 jours. Compression `mod_deflate` des réponses texte (HTML, CSS, JS, JSON, iCalendar, SVG). Vérifié par `tests/apache.sh`.

### Erreurs et retours d'action
- Une erreur de chargement offre toujours une issue : « Réessayer » (pages : `retry_notice_html()` ; faits marquants), choix précédent restauré (navigation du live), nouvel essai automatique (classement). Message dans une zone `role="status"` toujours présente (vide sans erreur), pour être annoncé de façon fiable.
- Une action sans effet visible confirme : « Copier l'adresse » devient « Adresse copiée » 2 s et l'annonce ; si le presse-papiers est indisponible, l'adresse est sélectionnée pour une copie manuelle.
- `[hidden]` force `display: none` (une classe avec `display: grid|flex` ne doit pas le contredire).
- Toucher : `touch-action: manipulation` sur liens, boutons et champs ; surbrillance au toucher à 12 % de `--ink`.

### Tests
- `bash tests/run.sh` (et `--reel` pour l'API réelle) : plan détaillé et résultats attendus dans `tests/README.md`. Toute correction de bug ajoute un test qui échouait avant la correction.
- Accessibilité : axe-core (`npm install`, dépendance de test seulement) passe sur toutes les pages dans les deux thèmes (E14). `tests/contrast.py` vérifie les jetons mais ignore l'opacité : ne pas baisser l'opacité d'un texte, changer plutôt de jeton.

### Classement, pulsation, mobile
- Classement : service `f1_get_classification()`, endpoint `api/livetiming_classification.php` (refusé hors `?demo=`). Vue par défaut : position, pilote, écart, pneu ; détails dans un `<details>` par ligne. Pilotes et écuries simulés : fictifs.
- Pulsation : le JS compare chaque réponse à la précédente et ajoute `.pulse` (600 ms) sur la ligne ou la cellule modifiée ; aucune animation si `prefers-reduced-motion`.
- Actualisation automatique (`livetiming.js` 30 s, `classement.js` 10 s) : en pause quand l'onglet est caché (`visibilitychange`), actualisation immédiate au retour. Toute nouvelle actualisation périodique doit faire de même.
- Heures affichées par le JS : toujours en heure de Paris via `Intl.DateTimeFormat` (`timeZone: 'Europe/Paris'`), comme le serveur, jamais l'heure locale du navigateur.
- Navigation : 5 liens (Accueil, Calendrier, Pilotes et écuries, Championnat, Crédits), sans le live timing. Libellé « Pilotes et écuries » au-delà de 1024 px, « Pilotes » en dessous (`.nav-suite` masquée). Jusqu'à 760 px, la `<nav>` devient une barre d'onglets fixe en bas, de 4 onglets (5 au plus) : « Crédits » (`.nav-secondaire`) n'y figure pas et reste dans le pied de page ; entre 761 et 1024 px, en-tête resserré, sans « Crédits ». Icône de l'onglet Pilotes : `icon('helmet')`.
- Mobile : paliers 640, 760 et 1024 px seulement, aucun défilement horizontal de la page dès 320 px ; actions fréquentes du live dans `.live-actions` (collante, au-dessus des onglets jusqu'à 760 px) ; toute cible isolée fait au moins 44 × 44 px.
- Focus non masqué (WCAG 2.4.11) : `scroll-padding-bottom` sur `:root` réserve la hauteur de la barre d'onglets (mobile) et de `.live-actions` (`--live-actions-h`). Tout nouvel élément fixe ou collant en bas d'écran doit s'y ajouter.
- Fenêtres modales : `<dialog>` natif ouvert par `showModal()` (focus retenu, Échap, page inerte), fond par `::backdrop`, focus rendu au déclencheur à la fermeture.

---

## Comportement attendu de Claude

- **Respecter la structure existante** : ne pas proposer de nouveaux fichiers sans raison valable, et toujours placer le code au bon endroit selon les conventions ci-dessus.
- **Frameworks autorisés** : l'utilisation de frameworks JS/CSS (ex. Tailwind, Bootstrap, Alpine.js…) ou de bibliothèques PHP (via Composer) est autorisée si cela apporte une réelle valeur ajoutée. Privilégier des solutions légères et cohérentes avec le projet existant.
- **Centraliser les appels API** : tout nouveau besoin de données F1 passe par `lib/openf1.php`.
- **Cohérence visuelle** : tout ajout de style doit s'appuyer sur `style.css` et rester cohérent avec l'existant.
- **Langue** : les réponses, commentaires de code et messages utilisateur sont en **français**.
- **Projet non officiel** : ne pas utiliser les logos, marques ou assets officiels F1/FIA sans vérification préalable.

---

## Rappels utiles

- L'API utilisée est **OpenF1** (open-source, gratuite) — documentation : https://openf1.org
- Les données de session, météo, positions et timing viennent toutes de cette API.
- Ce projet est personnel et non commercial.

## Sécurité

- Aucune information sensible en clair dans le code autre que celle voulue (nom, prénom).
- Pas de clé d'API en clair — utiliser un fichier .env ou un fichier de config exclu du dépôt.
- Modifier le .gitignore si nécessaire pour protéger les fichiers sensibles.
- Analyser, corriger et éviter les failles de sécurité (XSS, injections, exposition de données, etc.).

## Interface
@DESIGN.md
- Avant toute modification visuelle, applique DESIGN.md.
- Réutilise un composant existant avant d'en créer un.
- Aucune couleur, taille ou espacement en dur : utilise les tokens.
- Si une règle manque ou gêne, propose de modifier DESIGN.md et attends mon
  accord. Ne la contourne pas en silence.
- Avant de terminer une page, passe la checklist de DESIGN.md et donne-moi
  le résultat, y compris les points non vérifiés.

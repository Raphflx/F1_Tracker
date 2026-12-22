#!/usr/bin/env bash
# Tests HTTP : pages, API, sécurité, cache et pannes d'OpenF1.
#   bash tests/http.sh
# Lance une fausse API OpenF1 (tests/mock-openf1.php) et le site avec le serveur
# intégré de PHP (pas de fastcgi_finish_request : teste le repli « mod_php »).
set -u
cd "$(dirname "$0")/.."

MOCK_PORT=${MOCK_PORT:-18081}
APP_PORT=${APP_PORT:-18090}
export MOCK_CTRL=$(mktemp -d)
export F1_CACHE_DIR=$(mktemp -d)/openf1
export F1_OPENF1_BASE_URL="http://127.0.0.1:$MOCK_PORT/v1"
export F1_NEWS_BASE_URL="http://127.0.0.1:$MOCK_PORT"   # flux d'actualités fictif (même fausse API)
APP="http://127.0.0.1:$APP_PORT"
ANNEE=$(date -u +%Y)
DERNIER_GP=$((ANNEE * 100 + 9))

PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:$MOCK_PORT tests/mock-openf1.php >/dev/null 2>&1 & MOCK_PID=$!
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:$APP_PORT >/dev/null 2>&1 & APP_PID=$!
trap 'kill $MOCK_PID $APP_PID 2>/dev/null; rm -rf "$MOCK_CTRL" "$(dirname "$F1_CACHE_DIR")"' EXIT
sleep 1
# Un port déjà pris (ancien serveur) fausserait tous les tests : on s'arrête
if ! kill -0 $MOCK_PID 2>/dev/null || ! kill -0 $APP_PID 2>/dev/null; then
  echo "Port $MOCK_PORT ou $APP_PORT déjà utilisé : arrêtez l'ancien serveur (ou changez MOCK_PORT / APP_PORT)." >&2
  exit 2
fi

TOTAL=0; ECHECS=0
verifier() { # id, libellé, attendu, obtenu
  TOTAL=$((TOTAL + 1))
  if [ "$3" = "$4" ]; then printf 'OK    %-4s %s\n' "$1" "$2"
  else ECHECS=$((ECHECS + 1)); printf 'ÉCHEC %-4s %s\n       attendu : %s\n       obtenu  : %s\n' "$1" "$2" "$3" "$4"; fi
}
# X-F1-Complet : page complète même cache vide (sans lui, page d'attente : H42)
code()  { curl -s -H 'X-F1-Complet: 1' -o /dev/null -m 20 -w '%{http_code}' "$APP/$1"; }
temps() { curl -s -H 'X-F1-Complet: 1' -o /dev/null -m 20 -w '%{time_total}' "$APP/$1" | awk '{printf "%d", $1 * 1000}'; }
page()  { curl -s -H 'X-F1-Complet: 1' -m 20 "$APP/$1"; }
# Attend qu'une condition soit vraie pour toutes les entrées du cache (15 s max).
# $1 : expression PHP sur $e (entrée décodée), ex. '$e["failed_at"] !== null'
attendre_cache() {
  for _ in $(seq 1 50); do
    ok=$(for f in "$F1_CACHE_DIR"/*.php; do php -r '$g="<?php exit; ?>\n"; $e=json_decode(substr(file_get_contents($argv[1]),strlen($g)),true); echo ('"$1"') ? 1 : 0;' "$f"; done | grep -c 0)
    [ "$ok" = "0" ] && return 0; sleep 0.3
  done
  echo "       (attente dépassée : $1)"
}
# Attend qu'aucun rafraîchissement ne tienne de verrou (deux contrôles espacés)
attendre_verrous() {
  for _ in $(seq 1 50); do
    libres=1; for l in "$F1_CACHE_DIR"/*.lock; do [ -e "$l" ] && ! flock -n "$l" true && libres=0; done
    if [ $libres = 1 ]; then sleep 0.5; libres=1; for l in "$F1_CACHE_DIR"/*.lock; do [ -e "$l" ] && ! flock -n "$l" true && libres=0; done; [ $libres = 1 ] && return 0; fi
    sleep 0.3
  done
}
vieillir_cache() { for f in "$F1_CACHE_DIR"/*.php; do php -r '$g="<?php exit; ?>\n"; $r=file_get_contents($argv[1]); $e=json_decode(substr($r,strlen($g)),true); $e["fetched_at"]-=40*86400; $e["failed_at"]=null; file_put_contents($argv[1],$g.json_encode($e));' "$f"; done; }

PAGES="driver.php?year=$ANNEE&number=12 championship.php index.php calendar_year.php calendar.php?year=$ANNEE grandprix.php?meeting_key=$DERNIER_GP grandprix.php?meeting_key=$((ANNEE * 100 + 8)) livetiming.php livetiming.php?demo=live livetiming.php?demo=finished credits.php"

# --- Pages ---------------------------------------------------------------
res=""; for p in $PAGES; do res="$res $(code "$p")"; done
verifier H1 "Toutes les pages répondent 200" " 200 200 200 200 200 200 200 200 200 200 200" "$res"
verifier H2 "Grand Prix sans clé ou clé invalide : 400" "400 400" "$(code grandprix.php) $(code 'grandprix.php?meeting_key=abc')"
verifier H3 "Grand Prix inconnu : 200 + message clair" "1" "$(page 'grandprix.php?meeting_key=999999' | grep -c 'Aucun Grand Prix ne correspond')"

ANNULE=$((ANNEE * 100 + 2))
cal=$(page "calendar.php?year=$ANNEE")
verifier H3b "GP annulé : ligne « Annulé », non numéroté, hors bande de saison (8 manches)" "1 8" \
  "$(echo "$cal" | grep -A12 "meeting_key=$ANNULE" | grep -c '>Annulé<') $(echo "$cal" | grep -o '<li class="is-\(past\|next\|live\|upcoming\)"' | wc -l | tr -d ' ')"
verifier H3c "GP annulé : avis sur sa page et sessions « Annulée »" "1 5" \
  "$(page "grandprix.php?meeting_key=$ANNULE" | grep -c 'Ce Grand Prix est annulé') $(page "grandprix.php?meeting_key=$ANNULE" | grep -c '<span>Annulée</span>')"

PASSE=$((ANNEE * 100 + 8))
gp=$(page "grandprix.php?meeting_key=$PASSE")
gpq=$(page "grandprix.php?meeting_key=$PASSE&session=$((PASSE * 10 + 3))")
verifier H3d "GP passé : 5 onglets, course affichée par défaut, vainqueur en tête" "5 1 1" \
  "$(echo "$gp" | grep -c 'href="grandprix.php?meeting_key=.*&amp;session=') $(echo "$gp" | grep -A1 'aria-current="page">$' | grep -c '>Course<') $(echo "$gp" | grep -A12 'class="is-first"' | grep -c '>Numéro 2</span>')"
verifier H3e "GP passé : course (25 pts, « Abandon, 12 tours », +1 tour ×3) et qualifications Q1/Q2/Q3, « Non classé »" "1 1 3 1 1" \
  "$(echo "$gp" | grep -c 'c-pts">25</td>') $(echo "$gp" | grep -c '>Abandon, 12.*tours</td>') $(echo "$gp" | grep -c '>+1 tour</td>') $(echo "$gpq" | grep -c '>Q3</th>') $(echo "$gpq" | grep -c '>Non classé</td>')"
verifier H3j "Course : grille (P02 gagne 1 place), 19 rubans, train découpé fusionné, gomme inconnue, relais absents, croix" "1 19 1 1 1 1" \
  "$(echo "$gp" | grep -A12 'class="is-first"' | grep -c 'Gagne 1 place') $(echo "$gp" | grep -o '<svg class="ruban" ' | wc -l | tr -d ' ') $(echo "$gp" | grep -c 'Tendres tours 1 à 20, durs tours 21 à 57') $(echo "$gp" | grep -c 'Pneus inconnus tours 1 à 30, durs') $(echo "$gp" | grep -c 'Pneus non fournis par OpenF1') $(echo "$gp" | grep -c 'ruban-croix" x=')"
verifier H3k "?session= inconnue ou d'un autre GP : session par défaut ; à venir : date ; aucun tableau" "1 1 0" \
  "$(page "grandprix.php?meeting_key=$PASSE&session=1" | grep -A1 'aria-current="page">$' | grep -c '>Course<') $(page "grandprix.php?meeting_key=$DERNIER_GP&session=$((DERNIER_GP * 10 + 4))" | grep -c 'La course a lieu ') $(page "grandprix.php?meeting_key=$DERNIER_GP" | grep -c '<table')"
verifier H3f "GP à venir ou annulé : aucun tableau de résultats" "0 0" \
  "$(page "grandprix.php?meeting_key=$DERNIER_GP" | grep -c 'class="res-table') $(page "grandprix.php?meeting_key=$ANNULE" | grep -c 'class="res-table')"

ch=$(page "championship.php")
verifier H3g "Championnat : 20 pilotes, 10 écuries, après la manche 7 sur 8, pas encore de champion" "20 10 1 0" \
  "$(echo "$ch" | sed -n '/titre-pilotes/,/titre-equipes/p' | grep -c '<tr data-team-colour') $(echo "$ch" | sed -n '/titre-equipes/,$p' | grep -c '<tr data-team-colour') $(echo "$ch" | grep -c 'après la manche 7 sur 8') $(echo "$ch" | grep -c 'Champion :')"
verifier H3h "Championnat : le pilote 2 prend la tête au dernier GP (▲1 / ▼1, +25)" "1 1 1" \
  "$(echo "$ch" | grep -c 'Gagne 1 place') $(echo "$ch" | grep -c 'Perd 1 place') $(echo "$ch" | grep -A13 'number=12"' | grep -c 'c-gp">+25<')"
verifier H3i "Championnat : saison précédente complète (champion), GP inconnu ignoré, saison vide" "2 1 1" \
  "$(page "championship.php?year=$((ANNEE - 1))" | grep -c 'Champion :') $(page "championship.php?year=$ANNEE&apres=999" | grep -c 'après la manche 7 sur 8') $(page 'championship.php?year=2030' | grep -c 'Aucun classement publié')"

# --- Faits marquants -------------------------------------------------------
COURSE_PASSEE=$((ANNEE * 1000 + 84))
hl=$(page "api/race_highlights.php?session_key=$COURSE_PASSEE")
verifier H24 "Faits marquants : meilleur tour P03 79.5 s, vitesse P05 335, arrêt P07 2.1 s, 12 dépassements dont 5 par P04" \
  "P03 79.5 2 | P05 335 | P07 2.1 stop | 12 P04 5" \
  "$(echo "$hl" | php -r '$d=json_decode(stream_get_contents(STDIN),true)["data"]; $f=$d["fastest_lap"]; $v=$d["top_speed"]; $a=$d["fastest_stop"]; $o=$d["overtakes"]; echo "{$f["acronym"]} {$f["time"]} {$f["lap"]} | {$v["acronym"]} {$v["speed"]} | {$a["acronym"]} {$a["duration"]} {$a["kind"]} | {$o["count"]} {$o["acronym"]} {$o["driver_count"]}";')"
verifier H25 "Faits marquants : sans session → 400 ; essais, course à venir ou annulée → 404" "400 404 404 404" \
  "$(code api/race_highlights.php) $(code "api/race_highlights.php?session_key=$((ANNEE * 1000 + 80))") $(code "api/race_highlights.php?session_key=$((ANNEE * 1000 + 94))") $(code "api/race_highlights.php?session_key=$((ANNEE * 1000 + 24))")"
verifier H26 "Faits marquants : bloc sur la course d'un GP passé (1, avec 4 tuiles), aucun sur un GP à venir" "1 4 0" \
  "$(page "grandprix.php?meeting_key=$((ANNEE * 100 + 8))" | grep -c 'data-highlights data-session-key') $(page "grandprix.php?meeting_key=$((ANNEE * 100 + 8))" | grep -c 'class=\"highlight\" data-fait') $(page "grandprix.php?meeting_key=$DERNIER_GP" | grep -c 'data-highlights data-session-key')"

# --- Fiche pilote -----------------------------------------------------------
# P02 (n° 12) : gagne les courses à partir du 6e GP (3 victoires), 2e avant ; jamais en pole
# Valeur d'un libellé du bilan : premier nombre du <dd> qui suit le <dt>
bilan() { echo "$1" | tr -d '\n' | grep -oE "<dt>$2</dt> *<dd>[0-9]+" | grep -oE '[0-9]+$'; }
fp=$(page "driver.php?year=$ANNEE&number=12")
verifier H27 "Fiche P02 : 1er au championnat, 3 victoires, 7 podiums, 0 pole, 0 abandon, 7 courses" "1 3 7 0 0 7" \
  "$(bilan "$fp" Championnat) $(bilan "$fp" Victoires) $(bilan "$fp" Podiums) $(bilan "$fp" "Pole positions") $(bilan "$fp" Abandons) $(bilan "$fp" Courses)"
verifier H28 "Fiche P20 (n° 30) : 7 abandons ; liens vers les fiches depuis le championnat (20) et les résultats d'un GP" "7 20 1" \
  "$(bilan "$(page "driver.php?year=$ANNEE&number=30")" Abandons) $(page championship.php | grep -c 'href="driver.php?year=') $([ "$(page "grandprix.php?meeting_key=$((ANNEE * 100 + 8))" | grep -c 'href="driver.php?year=')" -ge 20 ] && echo 1)"
verifier H29 "Fiche pilote : sans numéro → 400, pilote sans résultat → 404 + message" "400 404 1" \
  "$(code driver.php) $(code "driver.php?year=$ANNEE&number=99") $(page "driver.php?year=$ANNEE&number=99" | grep -c 'Aucun résultat pour ce pilote')"
# --- Page des pilotes ------------------------------------------------------
pp=$(page "drivers.php?year=$ANNEE")
ordreCh=$(page "championship.php?year=$ANNEE" | grep -oE 'href="team\.php[^>]*>.*class="res-nom">[^<]+' | sed 's/.*>//' | tr '\n' '|')
ordreP=$(echo "$pp" | grep -oE 'class="team-link"[^>]*>[^<]+' | sed 's/.*>//' | tr '\n' '|')
verifier H31a "Pilotes : 20 liens vers les fiches, 10 écuries dans l'ordre des constructeurs" "20 10 oui" \
  "$(echo "$pp" | grep -oE "href=\"driver\.php\?year=$ANNEE&amp;number=[0-9]+\"" | sort -u | wc -l | tr -d ' ') $(echo "$pp" | grep -c 'class="team-link"') $([ -n "$ordreP" ] && [ "$ordreP" = "$ordreCh" ] && echo oui || echo "« $ordreP » ≠ « $ordreCh »")"
# --- Écuries ------------------------------------------------------------------
verifier H39 "Pilotes et écuries : titre, 10 liens vers les fiches écurie" "1 1 10" \
  "$(echo "$pp" | grep -c '<title>Pilotes et écuries') $(echo "$pp" | grep -c '<h1[^>]*>Pilotes et écuries') $(echo "$pp" | grep -oE 'href="team\.php\?year=[0-9]+&amp;nom=[^"]+"' | sort -u | wc -l | tr -d ' ')"
fe=$(page "team.php?year=$ANNEE&nom=%C3%89curie+1")
verifier H39b "Fiche Écurie 1 : 200, 2 pilotes, 7 GP, 8 actualités triées, liens sûrs, titre piégé échappé" "200 2 7 8 Article_3 8 0 0 1" \
  "$(code "team.php?year=$ANNEE&nom=%C3%89curie+1") $(echo "$fe" | grep -oE 'href="driver\.php\?year=[0-9]+&amp;number=[0-9]+"' | sort -u | wc -l | tr -d ' ') $(echo "$fe" | grep -cE 'class="team-round( is-[a-z]+)?"') $(echo "$fe" | grep -c 'class="news-item"') $(echo "$fe" | grep -oE 'class="news-link"[^>]*>Article [0-9]+' | head -1 | grep -oE 'Article [0-9]+' | tr ' ' _) $(echo "$fe" | grep -c 'target="_blank" rel="noopener noreferrer"') $(echo "$fe" | grep -c 'javascript:') $(echo "$fe" | grep -c '<script>alert') $(echo "$fe" | grep -c '&lt;script&gt;alert(1)&lt;/script&gt;')"
verifier H39c "Fiche écurie : sans nom → 400, inconnue → 404 + message, nom piégé jamais renvoyé tel quel" "400 404 1 0" \
  "$(code "team.php?year=$ANNEE") $(code "team.php?year=$ANNEE&nom=Inconnue") $(page "team.php?year=$ANNEE&nom=Inconnue" | grep -c 'Aucune écurie') $(page "team.php?year=$ANNEE&nom=%3Cscript%3Ex%3C%2Fscript%3E" | grep -c '<script>x')"
touch "$MOCK_CTRL/news_down"
verifier H39d "Flux d'actualités en panne : page 200, message, le reste de la fiche affiché" "200 1 2" \
  "$(code "team.php?year=$ANNEE&nom=%C3%89curie+2") $(page "team.php?year=$ANNEE&nom=%C3%89curie+2" | grep -c 'actualités ne sont pas disponibles') $(page "team.php?year=$ANNEE&nom=%C3%89curie+2" | grep -oE 'href="driver\.php\?year=[0-9]+&amp;number=[0-9]+"' | sort -u | wc -l | tr -d ' ')"
rm -f "$MOCK_CTRL/news_down"
verifier H31e "Onglet « Pilotes » : sur toutes les pages, actif sur la liste et sur une fiche" "11 1 1" \
  "$(for p in $PAGES; do page "$p" | grep -c 'href="drivers.php"'; done | awk '{t+=$1} END{print t}') $(echo "$pp" | grep -c 'href="drivers.php" aria-current="page"') $(page "driver.php?year=$ANNEE&number=12" | grep -c 'href="drivers.php" aria-current="page"')"
verifier H31f "Pilotes : saison invalide ignorée (200), fiche → retour vers la liste de sa saison" "200 1" \
  "$(code 'drivers.php?year=abc') $(page "driver.php?year=$ANNEE&number=12" | grep -c "class=\"back-link\" href=\"drivers.php?year=$ANNEE\"")"
# --- Évolution du championnat (graphique) -------------------------------------
ch() { page "championship.php?year=$ANNEE$1"; }
sel() { grep -o 'class="evo-line is-selected"' | wc -l | tr -d ' '; }
verifier H38 "Évolution : 20 lignes, 5 pilotes mis en avant par défaut, tableau de 20 pilotes × 7 manches" "20 5 20 140" \
  "$(ch '' | grep -c '<path class="evo-line') $(ch '' | sel) $(ch '' | sed -n '/evo-table/,/<\/table>/p' | grep -c '<th scope="row"') $(ch '' | sed -n '/evo-table/,/<\/table>/p' | grep -c '<td class="c-num"')"
verifier H38b "Évolution : choix par l'adresse, valeurs inconnues ignorées, 8 au plus, vide = aucun, formulaire sans JS" "2 1 8 0 2" \
  "$(ch '&pilotes=12,30' | sel) $(ch '&pilotes=99,abc,12' | sel) $(ch '&pilotes=11,12,13,14,15,16,17,18,19,20' | sel) $(ch '&pilotes=' | sel) $(ch '&pilotes%5B%5D=12&pilotes%5B%5D=13' | sel)"
verifier H38c "Évolution : couleurs dans l'ordre du choix (n° 30 → 1, n° 12 → 2)" '30:1 12:2 ' \
  "$(ch '&pilotes=30,12' | grep -oE 'data-numero="[0-9]+"[^>]*data-slot="[0-9]"' | sed -E 's/data-numero="([0-9]+)".*data-slot="([0-9])"/\1:\2/' | sort -t: -k2 | tr '\n' ' ')"
nbEtiq=$(ch '&pilotes=tout' | grep -o '<text class="evo-label"[^>]*>' | grep -vc ' hidden')
verifier H38d "Évolution « Tout » : ?pilotes=tout → toutes les lignes, acronymes là où il y a la place (1 à 19), aucune couleur, lien « Tout »" "1 oui 0 1" \
  "$(ch '&pilotes=tout' | grep -c 'class="evo-chart is-tout"') $([ "$nbEtiq" -ge 1 ] && [ "$nbEtiq" -lt 20 ] && echo oui || echo "$nbEtiq") $(ch '&pilotes=tout' | sel) $(ch '' | grep -c 'pilotes=tout#evolution')"
verifier H30 "OpenF1 « No results found » (404) traité comme une liste vide : saison sans GP → 200 et []" '200 {"data":[],"error":null}' \
  "$(code 'api/meetings.php?year=2031') $(page 'api/meetings.php?year=2031')"

# --- Accueil et messages d'erreur ------------------------------------------------
acc=$(page index.php)
verifier H40 "Accueil : podium de la dernière course (3 pilotes, 3 rubans, légende), bouton vers sa session, prochain Grand Prix" "3 3 1 1 1" \
  "$(echo "$acc" | grep -c 'class="res-pilote"') $(echo "$acc" | grep -c 'class="ruban"') $(echo "$acc" | grep -c 'aria-label="Légende des pneus"') $(echo "$acc" | grep -cE 'grandprix\.php\?meeting_key=[0-9]+&amp;session=[0-9]+">Voir la course') $(echo "$acc" | grep -c '>Voir les horaires<')"
verifier H41 "Noms OpenF1 en français : aucun « … Grand Prix » anglais ni « Race » sur les pages et dans l'agenda" "0" \
  "$( (for p in index.php "calendar.php?year=$ANNEE" "championship.php?year=$ANNEE" "driver.php?year=$ANNEE&number=12" "team.php?year=$ANNEE&nom=%C3%89curie+1" livetiming.php "api/agenda.php?year=$ANNEE"; do page "$p"; done) | grep -cE '(Italian|Bahrain|British|Belgian|Dutch|Spanish|Austrian|Monaco|Hungarian) Grand Prix|>Race<|SUMMARY:Race|Practice [123]')"

# --- Agenda (.ics) --------------------------------------------------------
hdr=$(curl -s -D - -o /dev/null "$APP/api/agenda.php?meeting_key=$DERNIER_GP")
ics1=$(page "api/agenda.php?meeting_key=$DERNIER_GP"); ics2=$(page "api/agenda.php?meeting_key=$DERNIER_GP")
verifier H19 "Agenda d'un GP : text/calendar en pièce jointe, 5 sessions, UID stables" "1 1 5 oui" \
  "$(echo "$hdr" | grep -ci '^content-type: text/calendar') $(echo "$hdr" | grep -ci '^content-disposition: attachment') $(echo "$ics1" | grep -c '^BEGIN:VEVENT') $([ "$(echo "$ics1" | grep '^UID')" = "$(echo "$ics2" | grep '^UID')" ] && echo oui)"
saison=$(page "api/agenda.php?year=$ANNEE"); courses=$(page "api/agenda.php?year=$ANNEE&type=courses")
verifier H20 "Abonnement saison : 48 sessions dont 5 annulées ; courses seulement : 9" "48 5 9" \
  "$(echo "$saison" | grep -c '^BEGIN:VEVENT') $(echo "$saison" | grep -c '^STATUS:CANCELLED') $(echo "$courses" | grep -c '^BEGIN:VEVENT')"
verifier H21 "Agenda : paramètres absents → 400, GP inconnu → 404, en texte simple" "400 404 text/plain" \
  "$(code api/agenda.php) $(code 'api/agenda.php?meeting_key=999999') $(curl -s -D - -o /dev/null "$APP/api/agenda.php" | grep -i '^content-type' | grep -o 'text/plain')"
verifier H22 "Agenda : en-tête Host malveillant jamais recopié dans les liens" "0" \
  "$(curl -s -H 'Host: evil.test"><script>' "$APP/api/agenda.php?meeting_key=$DERNIER_GP" | grep -c 'evil')"
verifier H23 "Boutons agenda : GP à venir oui, GP passé non ; calendrier avec abonnements webcal" "1 0 2" \
  "$(page "grandprix.php?meeting_key=$DERNIER_GP" | grep -c 'api/agenda.php?meeting_key=') $(page "grandprix.php?meeting_key=$((ANNEE * 100 + 8))" | grep -c 'api/agenda.php?meeting_key=') $(page "calendar.php?year=$ANNEE" | grep -c 'href="webcal://')"

# --- API ---------------------------------------------------------------
verifier H4 "API statut sans session_key : 400 JSON" '400 {"data":null,"error":"session_key manquant ou invalide."}' \
  "$(code api/livetiming_status.php) $(page api/livetiming_status.php)"
verifier H5 "API classement hors démo : refusée (404)" "404" "$(code 'api/livetiming_classification.php?session_key=1')"
verifier H6 "API classement en démo : 20 pilotes" "20" \
  "$(page 'api/livetiming_classification.php?session_key=1&demo=live' | php -r 'echo count(json_decode(stream_get_contents(STDIN),true)["data"]);')"
verifier H7 "API saisons : JSON avec l'année en cours" "1" "$(page api/years.php | grep -c "$ANNEE")"

# --- Sécurité ------------------------------------------------------------
x=$(page 'calendar.php?year=<script>alert(1)</script>' ; page 'livetiming.php?demo=<script>x</script>&piste=<b>&tour=<i>'; page 'grandprix.php?meeting_key=1<script>')
verifier H8 "Paramètres malveillants jamais renvoyés tels quels" "0" "$(echo "$x" | grep -ci '<script>\(alert\|x\)\|<b>\|<i>')"
inline=0; for p in $PAGES; do
  n=$(page "$p" | grep -cE '<script>|<script [^>]*>[^<]+</script>| style="| on[a-z]+="'); inline=$((inline + n)); done
verifier H9 "Aucun script ni style en ligne (CSP 'self')" "0" "$inline"
verifier H10 ".htaccess bloque cache/ et tests/" "2" "$(grep -cE 'RedirectMatch 404 "\^/\(\.\*/\)\?(cache|tests)/"' .htaccess)"
verifier H10b ".htaccess bloque node_modules/ et package(-lock).json" "2" \
  "$(grep -cE 'RedirectMatch 404 "(\^/\(\.\*/\)\?node_modules/|/package\(-lock\)\?\\\.json\$)"' .htaccess)"

# --- Performance (lot 2 de l'audit) ------------------------------------
html=""; for p in $PAGES; do html="$html$(page "$p")"; done
verifier H31 "Plans en SVG générés, drapeaux en WebP : aucune autre image" "0 0 0" \
  "$(ls img/circuits | grep -vc '\.svg$') $(ls img/drapeaux | grep -v '^LICENSE-flag-icons\.txt$' | grep -vc '\.webp$') $(echo "$html" | grep -cE 'img/(circuits|drapeaux)/[^"]*\.(png|jpe?g)')"
gros=$(find img/circuits -name '*.svg' -size +20k | wc -l); grosD=$(find img/drapeaux -name '*.webp' -size +3k | wc -l)
actifs=$(cat img/circuits/*.svg | grep -ciE '<script|<foreignObject|href=| on[a-z]+=')
nbW="$(ls img/circuits | grep -c '\.svg$') $(ls img/drapeaux | grep -c '\.webp$')"
verifier H32 "26 plans SVG ≤ 20 Ko sans contenu actif, 21 drapeaux WebP ≤ 3 Ko" "26 21 0 0 0" "$nbW $gros $grosD $actifs"
formats=$(php -r 'foreach (glob("img/drapeaux/*.webp") as $f) { [$l, $h] = getimagesize($f); echo "{$l}x{$h}\n"; }' | sort -u | tr '\n' ' ')
verifier H32c "Drapeaux flag-icons : 4:3 (56 × 42), licence MIT jointe et citée dans les crédits" "56x42  1 1" \
  "$formats $(grep -c 'Panayiotis Lipiridis' img/drapeaux/LICENSE-flag-icons.txt 2>/dev/null || echo 0) $(page credits.php | grep -q 'github.com/lipis/flag-icons' && echo 1 || echo 0)"
attrs=$(for p in index.php "calendar.php?year=$ANNEE" "driver.php?year=$ANNEE&number=12"; do page "$p"; done \
  | grep -oE '<img class="flag"[^>]*>' | grep -oE 'width="[0-9]+" height="[0-9]+"' | sort -u | tr '\n' ' ')
verifier H32d "Drapeaux : dimensions déclarées en 4:3 (pas de décalage au chargement)" 'width="28" height="21" ' "$attrs"
verifier H32b "Page d'un GP : plan SVG du circuit affiché" "1" \
  "$(page "grandprix.php?meeting_key=$((ANNEE * 100 + 9))" | grep -c 'src="img/circuits/[a-z-]*\.svg"')"
nonVersionnes=$(echo "$html" | grep -oE '(<script src|<link rel="stylesheet" href)="[^"]*"' | grep -vc '?v=[0-9]')
verifier H33 "CSS et JS des pages versionnés (?v=)" "0" "$nonVersionnes"
verifier H34 "Plan : prioritaire sur la page d'un GP, différé sur l'accueil (sous le podium)" "1 1" \
  "$(page "grandprix.php?meeting_key=$((ANNEE * 100 + 9))" | grep -c 'fetchpriority="high"') $(page index.php | grep -c 'class="home-next-plan".*loading="lazy"')"
verifier H35 "Police ≤ 60 Ko (axes limités à ceux du site)" "1" "$([ "$(wc -c < fonts/archivo-variable.woff2)" -le 61440 ] && echo 1)"
verifier H36 ".htaccess : cache des fichiers statiques et compression" "1 1 1" \
  "$(grep -c 'immutable' .htaccess) $(grep -c 'max-age=2592000' .htaccess) $(grep -c 'AddOutputFilterByType DEFLATE' .htaccess)"

# --- Cache ---------------------------------------------------------------
fichiers=$(ls "$F1_CACHE_DIR" | grep -vE '\.lock$' | grep -c '\.php$'); json=$(ls "$F1_CACHE_DIR" | grep -c '\.json$')
verifier H11 "Cache rempli en fichiers .php gardés, aucun .json" "oui 0" "$([ "$fichiers" -gt 0 ] && echo oui) $json"
un=$(ls "$F1_CACHE_DIR" | grep '\.php$' | head -1)
mkdir -p cache/openf1 && cp "$F1_CACHE_DIR/$un" cache/openf1/test-web.php
verifier H12 "Fichier de cache demandé par le web : corps vide" "0" "$(curl -s "$APP/cache/openf1/test-web.php" | wc -c | tr -d ' ')"
rm -f cache/openf1/test-web.php; rmdir cache/openf1 cache 2>/dev/null

verifier H13 "Cache frais : réponse < 100 ms" "1" "$([ "$(temps "calendar.php?year=$ANNEE")" -lt 100 ] && echo 1 || echo "$(temps "calendar.php?year=$ANNEE") ms")"

echo 2000 > "$MOCK_CTRL/delay_ms"; vieillir_cache
t=$(temps "calendar.php?year=$ANNEE")
verifier H14 "Cache périmé, OpenF1 lente (2 s) : page servie < 300 ms (repli Content-Length)" "1" "$([ "$t" -lt 300 ] && echo 1 || echo "$t ms")"
# Seules les deux entrées du calendrier sont rafraîchies par cette visite
CAL_FRAIS='!in_array($e["key"], ["meetings?year='$ANNEE'", "sessions?year='$ANNEE'"], true) || time() - $e["fetched_at"] < 600'
verifier H14b "… puis le cache est bien rafraîchi en arrière-plan" "ok" "$(attendre_cache "$CAL_FRAIS" && echo ok)"
echo 0 > "$MOCK_CTRL/delay_ms"

touch "$MOCK_CTRL/down"; vieillir_cache
page "calendar.php?year=$ANNEE" >/dev/null   # 1re visite : le rafraîchissement échoue en arrière-plan
attendre_cache '!in_array($e["key"], ["meetings?year='$ANNEE'", "sessions?year='$ANNEE'"], true) || $e["failed_at"] !== null'
t=$(temps "calendar.php?year=$ANNEE"); n=$(page "calendar.php?year=$ANNEE" | grep -c 'OpenF1 ne répond pas pour le moment. Affichage des données du')
verifier H15 "OpenF1 en panne avec cache : page < 300 ms + mention datée" "1 1" "$([ "$t" -lt 300 ] && echo 1 || echo "$t ms") $n"

attendre_verrous
rm -rf "$F1_CACHE_DIR"
echo 5000 > "$MOCK_CTRL/delay_ms"; rm -f "$MOCK_CTRL/down"
t=$(temps "calendar.php?year=$ANNEE"); n=$(page "calendar.php?year=$ANNEE" | grep -c 'n’a pas pu être chargé')
verifier H16 "OpenF1 muette sans cache : abandon en ~3 s + message d'erreur" "1 1" "$([ "$t" -ge 2900 ] && [ "$t" -lt 3600 ] && echo 1 || echo "$t ms") $n"
echo 0 > "$MOCK_CTRL/delay_ms"

# --- Cache vide ----------------------------------------------------------
# Page d'attente envoyée sans attendre OpenF1 (1 s par appel ici) ; api/ répond toujours en JSON
echo 1000 > "$MOCK_CTRL/delay_ms"; lents=""; manquantes=""
for p in index.php calendar_year.php "calendar.php?year=$ANNEE" championship.php drivers.php "driver.php?year=$ANNEE&number=12" "team.php?year=$ANNEE&nom=%C3%89curie+1" "grandprix.php?meeting_key=$DERNIER_GP" livetiming.php; do
  rm -f "$F1_CACHE_DIR"/*.php
  t=$(curl -s -o "$MOCK_CTRL/attente.html" -m 20 -w '%{time_total}' "$APP/$p" | awk '{printf "%d", $1 * 1000}')
  [ "$t" -lt 400 ] || lents="$lents $p=$t"
  grep -q 'data-attente-etat' "$MOCK_CTRL/attente.html" || manquantes="$manquantes $p"
done
verifier H42 "Cache vide, OpenF1 lente : 9 pages répondent en moins de 400 ms avec la page d'attente" "|" "$lents|$manquantes"
rm -f "$F1_CACHE_DIR"/*.php
verifier H42b "Cache vide : api/ reste en JSON ; paramètre piégé échappé dans la page d'attente ; page non mise en cache" "1 0 1" \
  "$(curl -s "$APP/api/years.php" | grep -c '^{"data"') $(curl -s "$APP/team.php?year=$ANNEE&nom=%22%3E%3Cscript%3Ealert(1)%3C/script%3E" | grep -c '<script>alert') $(curl -s -D - -o /dev/null "$APP/drivers.php" | grep -ci '^cache-control: no-store')"
echo 0 > "$MOCK_CTRL/delay_ms"; rm -f "$F1_CACHE_DIR"/*.php
sortie=$(F1_PAUSE_MS=1 php tools/prechauffer.php 2>&1); etat=$?
echo 1000 > "$MOCK_CTRL/delay_ms"; attente=""
for p in index.php calendar_year.php "calendar.php?year=$ANNEE" championship.php drivers.php "driver.php?year=$ANNEE&number=12" "team.php?year=$ANNEE&nom=%C3%89curie+1" "grandprix.php?meeting_key=$DERNIER_GP"; do
  curl -s -m 20 "$APP/$p" | grep -q 'data-attente-etat' && attente="$attente $p"
done
echo 0 > "$MOCK_CTRL/delay_ms"
verifier H43 "tools/prechauffer.php : muet, puis 8 pages affichées sans page d'attente" "0||" "$etat|$sortie|$attente"

# --- Dépôt ---------------------------------------------------------------
verifier H17 "cache/ ignoré par git" "cache/x.php" "$(git check-ignore cache/x.php)"
verifier H18 "Aucun secret dans le code suivi" "0" \
  "$(git ls-files -z | xargs -0 grep -IlE '(api[_-]?key|secret|password|bearer|token)\s*[:=]' -- 2>/dev/null | grep -v '^tests/' | wc -l | tr -d ' ')"

printf '\n%d tests, %d échec(s)\n' "$TOTAL" "$ECHECS"
[ "$ECHECS" -eq 0 ]

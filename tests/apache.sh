#!/usr/bin/env bash
# Tests du .htaccess avec un vrai Apache (facultatif : ignoré si Apache est absent).
#   bash tests/apache.sh
# Lance un Apache isolé (configuration temporaire, port APACHE_PORT) qui sert le dépôt
# avec AllowOverride All, puis vérifie les en-têtes de cache, la compression, les
# en-têtes de sécurité et les blocages. Les pages PHP ne sont pas exécutées (pas de
# module PHP) : seuls les fichiers statiques et les règles du .htaccess sont testés.
cd "$(dirname "$0")/.."
RACINE=$(pwd)
PORT=${APACHE_PORT:-18480}
BIN=$(command -v apache2 || command -v httpd || ls /usr/sbin/apache2 2>/dev/null)
MODULES=/usr/lib/apache2/modules
if [ -z "$BIN" ] || [ ! -d "$MODULES" ]; then
  echo "Apache absent : suite ignorée (apt install apache2 pour la lancer)."
  exit 0
fi
if curl -s -o /dev/null "http://127.0.0.1:$PORT/"; then
  echo "Port $PORT déjà utilisé : arrêtez l'ancien serveur (ou changez APACHE_PORT)."; exit 2
fi

TMP=$(mktemp -d); chmod 755 "$TMP"
UTILISATEUR=$( [ "$(id -u)" -eq 0 ] && echo www-data || id -un )
cat > "$TMP/httpd.conf" <<CONF
ServerRoot "$TMP"
ServerName 127.0.0.1
Listen 127.0.0.1:$PORT
PidFile "$TMP/httpd.pid"
ErrorLog "$TMP/error.log"
LoadModule mpm_event_module $MODULES/mod_mpm_event.so
LoadModule authz_core_module $MODULES/mod_authz_core.so
LoadModule mime_module $MODULES/mod_mime.so
LoadModule dir_module $MODULES/mod_dir.so
LoadModule alias_module $MODULES/mod_alias.so
LoadModule headers_module $MODULES/mod_headers.so
LoadModule filter_module $MODULES/mod_filter.so
LoadModule deflate_module $MODULES/mod_deflate.so
User $UTILISATEUR
Group $UTILISATEUR
TypesConfig /etc/mime.types
DocumentRoot "$RACINE"
<Directory "$RACINE">
  AllowOverride All
  Require all granted
</Directory>
CONF
if ! "$BIN" -f "$TMP/httpd.conf" -k start 2>"$TMP/start.log"; then
  echo "Apache n'a pas démarré :"; cat "$TMP/start.log" "$TMP/error.log" 2>/dev/null; rm -rf "$TMP"; exit 1
fi
trap '"$BIN" -f "$TMP/httpd.conf" -k stop 2>/dev/null; sleep 0.5; rm -rf "$TMP"' EXIT
for _ in $(seq 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT/style.css" && break; sleep 0.1; done

URL="http://127.0.0.1:$PORT"
TOTAL=0; ECHECS=0
verifier() { # id, libellé, attendu, obtenu
  TOTAL=$((TOTAL + 1))
  if [ "$3" = "$4" ]; then printf 'OK    %-4s %s\n' "$1" "$2"
  else ECHECS=$((ECHECS + 1)); printf 'ÉCHEC %-4s %s\n       attendu : %s\n       obtenu  : %s\n' "$1" "$2" "$3" "$4"; fi
}
valeur() { # chemin, en-tête [, options curl]
  curl -s -o /dev/null -D - "${@:3}" "$URL/$1" | tr -d '\r' | grep -i "^$2:" | head -1 | cut -d' ' -f2-
}
code() { curl -s -o /dev/null -w '%{http_code}' "$URL/$1"; }

verifier A1 "CSS versionné (?v=) : cache d'un an, immuable" "public, max-age=31536000, immutable" "$(valeur 'style.css?v=123' Cache-Control)"
verifier A2 "JS versionné (?v=) : cache d'un an, immuable" "public, max-age=31536000, immutable" "$(valeur 'script/theme.js?v=123' Cache-Control)"
verifier A3 "CSS sans version : revalidé à chaque visite" "no-cache" "$(valeur style.css Cache-Control)"
verifier A4 "Plans SVG, drapeaux WebP, police, favicon : 30 jours" \
  "public, max-age=2592000 public, max-age=2592000 public, max-age=2592000 public, max-age=2592000" \
  "$(valeur img/circuits/monza.svg Cache-Control) $(valeur img/drapeaux/it.webp Cache-Control) $(valeur fonts/archivo-variable.woff2 Cache-Control) $(valeur img/favicon/favicon.ico Cache-Control)"
verifier A5 "Compression gzip du CSS, du JS et des plans SVG" "gzip gzip gzip" \
  "$(valeur style.css Content-Encoding -H 'Accept-Encoding: gzip') $(valeur script/classement.js Content-Encoding -H 'Accept-Encoding: gzip') $(valeur img/circuits/monza.svg Content-Encoding -H 'Accept-Encoding: gzip')"
verifier A6 "Pas de recompression des images WebP (déjà compressées)" "" "$(valeur img/drapeaux/it.webp Content-Encoding -H 'Accept-Encoding: gzip')"
verifier A7 "En-têtes de sécurité (CSP, nosniff) sur les fichiers statiques" "1 nosniff" \
  "$(valeur style.css Content-Security-Policy | grep -c "default-src 'self'") $(valeur style.css X-Content-Type-Options)"
bloques=""
for chemin in tests/run.sh cache/x.php package.json package-lock.json node_modules/axe-core/package.json \
  tools/convertir-images.php tools/tracer-circuits.php .git/HEAD CLAUDE.md .htaccess; do
  # 404 (règle du .htaccess racine) ou 403 (.htaccess « deny » propre à cache/, s'il existe) : bloqué
  c=$(code "$chemin"); case $c in 403|404) c=bloqué ;; esac; bloques="$bloques $c"; done
verifier A8 "Fichiers internes jamais servis (tests, cache, npm, outils, .git, .md, .htaccess)" \
  " bloqué bloqué bloqué bloqué bloqué bloqué bloqué bloqué bloqué bloqué" "$bloques"
verifier A9 "Fichiers publics servis (plan SVG en image/svg+xml)" "200 200 200 image/svg+xml" \
  "$(code style.css) $(code img/circuits/monza.svg) $(code img/favicon/site.webmanifest) $(valeur img/circuits/monza.svg Content-Type)"

printf '\n%d tests, %d échec(s)\n' "$TOTAL" "$ECHECS"
[ "$ECHECS" -eq 0 ]

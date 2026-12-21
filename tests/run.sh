#!/usr/bin/env bash
# Lance toutes les suites de tests. --reel ajoute la vérification avec l'API OpenF1 réelle.
#   bash tests/run.sh [--reel]
cd "$(dirname "$0")/.."
echecs=0
lancer() { echo; echo "=== $1"; shift; "$@" || echecs=$((echecs + 1)); }

lancer "Unitaires"   php tests/unit.php
lancer "Contrastes"  python3 tests/contrast.py
lancer "HTTP"        bash tests/http.sh
lancer "Navigateur"  node tests/e2e.js
lancer "Apache (.htaccess)" bash tests/apache.sh
[ "${1:-}" = "--reel" ] && lancer "Données réelles OpenF1" php tests/real-data.php

echo; [ "$echecs" -eq 0 ] && echo "Toutes les suites passent." || echo "$echecs suite(s) en échec."
[ "$echecs" -eq 0 ]

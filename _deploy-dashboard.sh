#!/bin/sh
# Laedt Dashboard-Dateien hoch UND prueft sie auf dem Server auf Syntaxfehler.
set -e
K="$HOME/.ssh/hostinger_deploy"
H="u554408335@82.25.96.191"
P=65002
DT="domains/ganster.tech/public_html"
DD="domains/tobiasganster.de/public_html"
S1="/c/Users/Home/Desktop/ganster-tech-live"
S2="/c/Users/Home/Desktop/vibelink-website-live"

echo "== ganster.tech =="
scp -i "$K" -P $P -o BatchMode=yes "$S1/dashboard.php"      "$H:$DT/dashboard.php"
scp -i "$K" -P $P -o BatchMode=yes "$S1/daten-empfang.php"  "$H:$DT/daten-empfang.php"
echo "  hochgeladen"

echo "== tobiasganster.de =="
scp -i "$K" -P $P -o BatchMode=yes "$S2/zahlen.php" "$H:$DD/zahlen.php"
echo "  hochgeladen"

echo "== Syntaxpruefung auf dem Server =="
ssh -i "$K" -p $P -o BatchMode=yes "$H" "\
  php -l $DT/dashboard.php; \
  php -l $DT/daten-empfang.php; \
  php -l $DD/zahlen.php"

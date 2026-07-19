#!/bin/sh
# Deploy von ganster.tech auf Hostinger
# Nutzung: sh deploy.sh              -> Standard-Dateien
#          sh deploy.sh datei.html   -> nur diese
#          sh deploy.sh --bilder     -> zusaetzlich der images-Ordner
set -e
K="$HOME/.ssh/hostinger_deploy"
H="u554408335@82.25.96.191"
P=65002
D="domains/ganster.tech/public_html"
SRC="/c/Users/Home/Desktop/ganster-tech-live"

if [ "$1" = "--bilder" ]; then
  echo "== Bilder hochladen =="
  scp -i "$K" -P $P -o BatchMode=yes "$SRC"/images/* "$H:$D/images/"
  echo "  OK images"
  FILES="index.html"
elif [ -n "$1" ]; then
  FILES="$1"
else
  FILES="index.html zaehler.php zaehler.js statistik.php"
fi

echo "== Upload: $FILES =="
for f in $FILES; do
  if [ -f "$SRC/$f" ]; then
    scp -i "$K" -P $P -o BatchMode=yes "$SRC/$f" "$H:$D/$f"
    echo "  OK $f"
  else
    echo "  FEHLT: $f"
  fi
done

echo "== Kontrolle =="
ssh -i "$K" -p $P -o BatchMode=yes "$H" "ls -la $D/ | head -14"

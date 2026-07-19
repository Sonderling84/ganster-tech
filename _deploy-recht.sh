#!/bin/sh
set -e
K="$HOME/.ssh/hostinger_deploy"
H="u554408335@82.25.96.191"
P=65002
D="domains/ganster.tech/public_html"
SRC="/c/Users/Home/Desktop/ganster-tech-live"

echo "== Schriften-Ordner anlegen =="
ssh -i "$K" -p $P -o BatchMode=yes "$H" "mkdir -p $D/fonts"

echo "== Schriften hochladen (47 Dateien) =="
scp -i "$K" -P $P -o BatchMode=yes "$SRC"/fonts/* "$H:$D/fonts/"
echo "   OK"

echo "== Seiten hochladen =="
for f in index.html impressum.html datenschutz.html recht.css fonts.css; do
  scp -i "$K" -P $P -o BatchMode=yes "$SRC/$f" "$H:$D/$f"
  echo "   OK $f"
done

echo "== Kontrolle =="
ssh -i "$K" -p $P -o BatchMode=yes "$H" "ls $D/fonts | wc -l; ls -la $D/impressum.html $D/datenschutz.html"

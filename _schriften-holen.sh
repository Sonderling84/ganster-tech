#!/bin/sh
# Holt die Google-Schriften einmalig auf den eigenen Server.
set -e
cd /c/Users/Home/Desktop/ganster-tech-live
mkdir -p fonts

URL='https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Orbitron:wght@400;500;600;700;800;900&family=Barlow+Condensed:wght@400;500;600;700;800&family=Chakra+Petch:wght@400;500;600;700&family=Permanent+Marker&family=Audiowide&family=Teko:wght@400;500;600;700&family=Bebas+Neue&display=swap'
UA='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36'

echo "== CSS von Google holen =="
curl -sSL -A "$UA" "$URL" -o fonts-roh.css

echo "== Schriftdateien herunterladen =="
grep -o 'https://fonts.gstatic.com/[^)]*\.woff2' fonts-roh.css | sort -u > _liste.txt
i=0
: > _paare.txt
while read -r u; do
  i=$((i+1))
  name=$(printf 'gf%03d.woff2' "$i")
  if [ ! -f "fonts/$name" ]; then curl -sSL -A "$UA" "$u" -o "fonts/$name"; fi
  printf '%s|fonts/%s\n' "$u" "$name" >> _paare.txt
done < _liste.txt
echo "   $i Dateien"

echo "== URLs auf lokal umschreiben =="
cp fonts-roh.css fonts.css
while IFS='|' read -r u p; do
  sed -i "s#$u#$p#g" fonts.css
done < _paare.txt

echo "== Kontrolle =="
rest=$(grep -c 'gstatic\|googleapis' fonts.css || true)
echo "   verbliebene Google-Adressen: $rest"

rm -f fonts-roh.css _liste.txt _paare.txt
du -sh fonts

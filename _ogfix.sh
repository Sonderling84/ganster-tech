#!/bin/sh
set -e
cd /c/Users/Home/Desktop/ganster-tech-live
sed -i 's#images/og-preview.jpg#https://ganster.tech/images/vibelink-logo-poster.jpg#g' index.html
echo "=== jetzt eingetragen ==="
grep -n "og:image\|twitter:image" index.html
git add -A
git commit -q -m "Social-Vorschaubild repariert (Datei fehlte, 404) und auf absolute URL umgestellt"
echo "COMMITTED"

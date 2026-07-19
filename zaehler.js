/*
  VIBE.LINK — Seitenzaehler (einwilligungsfrei)
  Zaehlt Seitenaufrufe UND Download-Klicks.
  Keine Cookies, keine IP-Speicherung, kein Fremdserver.
  Einbinden mit:  <script src="zaehler.js" defer></script>
*/
(function () {
  function melde(name, herkunft) {
    try {
      var url = 'zaehler.php?p=' + encodeURIComponent(name)
              + '&r=' + encodeURIComponent(herkunft || '')
              + '&t=' + Date.now();
      new Image().src = url;
    } catch (e) {}
  }

  // 1) Seitenaufruf zaehlen
  try {
    var herkunft = '';
    if (document.referrer) {
      try {
        var h = new URL(document.referrer).hostname;
        if (h && h !== location.hostname) { herkunft = h; }
      } catch (e) {}
    }
    melde(location.pathname || '/', herkunft);
  } catch (e) {}

  // 2) Download-Klicks zaehlen (GitHub-Releases, .exe, .zip, /downloads/)
  try {
    document.addEventListener('click', function (ev) {
      var a = ev.target && ev.target.closest ? ev.target.closest('a') : null;
      if (!a || !a.href) { return; }
      var href = a.href.toLowerCase();
      var istDownload =
        href.indexOf('/releases/latest/download') !== -1 ||
        href.indexOf('/releases') !== -1 ||
        href.indexOf('/downloads/') !== -1 ||
        /\.(exe|zip|msi|dmg)(\?|$)/.test(href);
      if (istDownload) {
        var label = '/DOWNLOAD';
        if (href.indexOf('/releases/latest/download') !== -1) { label = '/DOWNLOAD-direkt'; }
        else if (href.indexOf('/releases') !== -1) { label = '/DOWNLOAD-releases-seite'; }
        melde(label, location.pathname);
      }
    }, true);
  } catch (e) { /* Zaehler darf die Seite niemals stoeren */ }
})();

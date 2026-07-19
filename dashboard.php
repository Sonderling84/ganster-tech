<?php
/*
  VIBE.LINK — Dashboard
  ---------------------------------------------------------------
  Eine Uebersicht ueber alles. Tabs pro Bereich.
  Aufruf: https://ganster.tech/dashboard.php?key=DEIN-SCHLUESSEL

  Quellen:
   - Anmeldungen + Support  -> ../vibelink-stats/n8n-daten.json  (von n8n geschickt)
   - App-Downloads          -> GitHub Releases-API (stuendlich zwischengespeichert)
   - Besucher               -> ../vibelink-stats/YYYY-MM.csv     (eigener Zaehler)
  ---------------------------------------------------------------
*/
$SCHLUESSEL = 'vl-neon-racer-4471';

if (!isset($_GET['key']) || !hash_equals($SCHLUESSEL, (string)$_GET['key'])) {
    header('HTTP/1.1 403 Forbidden');
    exit('Kein Zugriff.');
}

$ordner = __DIR__ . '/../vibelink-stats';
$tab    = isset($_GET['tab']) ? preg_replace('/[^a-z]/', '', $_GET['tab']) : 'start';
$monat  = isset($_GET['m'])   ? preg_replace('/[^0-9\-]/', '', $_GET['m'])  : date('Y-m');

/* ---------- n8n-Daten laden ---------- */
$n8n = array('registrierungen' => array(), 'feedback' => array(), '_aktualisiert' => null);
$pfad = $ordner . '/n8n-daten.json';
if (is_file($pfad)) {
    $roh = @file_get_contents($pfad);
    $tmp = json_decode($roh, true);
    if (is_array($tmp)) { $n8n = array_merge($n8n, $tmp); }
}
$regs = is_array($n8n['registrierungen']) ? $n8n['registrierungen'] : array();
$fbs  = is_array($n8n['feedback'])        ? $n8n['feedback']        : array();

/* Testeintraege erkennen, damit die Zahl oben ehrlich bleibt */
function istTest($eintrag) {
    $s = strtolower(json_encode($eintrag));
    foreach (array('.local', '.test', 'test@', 'mailtest', 'webhook-test', 'example.com') as $muster) {
        if (strpos($s, $muster) !== false) { return true; }
    }
    return false;
}
function feldSuchen($zeile, $namen, $standard = '') {
    foreach ($namen as $n) {
        foreach ($zeile as $k => $v) {
            if (strtolower($k) === strtolower($n) && $v !== null && $v !== '') { return $v; }
        }
    }
    return $standard;
}
function zeitAus($zeile) {
    $w = feldSuchen($zeile, array('createdAt','created_at','firstRunAt','datum','zeit','timestamp'));
    if (!$w) { return 0; }
    $t = strtotime((string)$w);
    return $t ? $t : 0;
}

$regsEcht = array(); $regsTest = 0;
foreach ($regs as $r) { if (istTest($r)) { $regsTest++; } else { $regsEcht[] = $r; } }

$jetzt = time();
$neu7  = 0;
foreach ($regsEcht as $r) { if (zeitAus($r) > $jetzt - 7 * 86400) { $neu7++; } }

/* nach Datum sortieren, neueste zuerst */
usort($regsEcht, function ($a, $b) { return zeitAus($b) - zeitAus($a); });
usort($fbs,      function ($a, $b) { return zeitAus($b) - zeitAus($a); });

/* ---------- Besucherzahlen aus dem eigenen Zaehler ---------- */
$seiten = array(); $tage = array(); $herkunft = array(); $besuchGesamt = 0;
$datei = $ordner . '/' . $monat . '.csv';
if (is_file($datei)) {
    $fh = fopen($datei, 'r');
    while (($z = fgets($fh)) !== false) {
        $t = explode(';', trim($z));
        if (count($t) < 4) { continue; }
        $besuchGesamt++;
        $tage[$t[0]]     = (isset($tage[$t[0]])     ? $tage[$t[0]]     : 0) + 1;
        $seiten[$t[2]]   = (isset($seiten[$t[2]])   ? $seiten[$t[2]]   : 0) + 1;
        $herkunft[$t[3]] = (isset($herkunft[$t[3]]) ? $herkunft[$t[3]] : 0) + 1;
    }
    fclose($fh);
}
arsort($seiten); arsort($herkunft); ksort($tage);

$monate = array();
if (is_dir($ordner)) {
    foreach (scandir($ordner) as $f) {
        if (preg_match('/^(\d{4}-\d{2})\.csv$/', $f, $m)) { $monate[] = $m[1]; }
    }
    rsort($monate);
}

/* ---------- App-Downloads von GitHub ---------- */
function githubDownloads($ordner) {
    $cache = $ordner . '/github-downloads.json';
    if (is_file($cache) && (time() - filemtime($cache)) < 3600) {
        $roh = @file_get_contents($cache);
        if ($roh) { return json_decode($roh, true); }
    }
    $url = 'https://api.github.com/repos/Sonderling84/vibelink-releases/releases';
    $roh = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_USERAGENT      => 'vibelink-dashboard',
            CURLOPT_HTTPHEADER     => array('Accept: application/vnd.github+json')
        ));
        $roh = curl_exec($ch);
        curl_close($ch);
    }
    if (!$roh) { return is_file($cache) ? json_decode(@file_get_contents($cache), true) : array(); }
    $daten = json_decode($roh, true);
    if (!is_array($daten)) { return array(); }
    $liste = array();
    foreach ($daten as $r) {
        $summe = 0; $installer = 0;
        if (!empty($r['assets'])) {
            foreach ($r['assets'] as $a) {
                $summe += (int)$a['download_count'];
                if (stripos($a['name'], '.exe') !== false && stripos($a['name'], 'blockmap') === false) {
                    $installer += (int)$a['download_count'];
                }
            }
        }
        $liste[] = array(
            'version'   => isset($r['tag_name'])     ? $r['tag_name'] : '?',
            'datum'     => isset($r['published_at']) ? substr($r['published_at'], 0, 10) : '',
            'gesamt'    => $summe,
            'installer' => $installer
        );
    }
    @file_put_contents($cache, json_encode($liste));
    return $liste;
}

$gh = githubDownloads($ordner);
$ghInstaller = 0; $ghGesamt = 0;
foreach ($gh as $r) { $ghInstaller += $r['installer']; $ghGesamt += $r['gesamt']; }

function balken($wert, $max, $breite = 26) {
    $n = $max > 0 ? (int)round(($wert / $max) * $breite) : 0;
    return str_repeat('#', max($n, 1));
}
function alter($zeitstempel) {
    if (!$zeitstempel) { return '—'; }
    $d = time() - $zeitstempel;
    if ($d < 3600)  { return max(1, (int)($d / 60)) . ' Min.'; }
    if ($d < 86400) { return (int)($d / 3600) . ' Std.'; }
    return (int)($d / 86400) . ' Tg.';
}
$link = '?key=' . urlencode($SCHLUESSEL) . '&tab=';

/* ---------- Zahlen der zweiten Seite (tobiasganster.de) ----------
   Die liegt auf demselben Server, aber in einem anderen Ordner.
   Statt querzugreifen fragen wir dort eine kleine Schnittstelle ab —
   das funktioniert unabhaengig davon, wie der Server die Ordner legt. */
function fremdeSeite($url, $schluessel) {
    $cache = __DIR__ . '/../vibelink-stats/fremd-cache.json';
    if (is_file($cache) && (time() - filemtime($cache)) < 900) {
        $roh = @file_get_contents($cache);
        if ($roh) { $d = json_decode($roh, true); if (is_array($d)) { return $d; } }
    }
    $roh = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url . '?key=' . urlencode($schluessel));
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_USERAGENT      => 'vibelink-dashboard'
        ));
        $roh = curl_exec($ch);
        curl_close($ch);
    }
    $d = $roh ? json_decode($roh, true) : null;
    if (!is_array($d)) {
        if (is_file($cache)) { $d = json_decode(@file_get_contents($cache), true); }
        return is_array($d) ? $d : array('fehler' => true);
    }
    @file_put_contents($cache, json_encode($d));
    return $d;
}
$fremd = fremdeSeite('https://tobiasganster.de/zahlen.php', $SCHLUESSEL);
$fremdOk = empty($fremd['fehler']);

$tabs = array(
    'start'  => 'GESAMT',
    'tech'   => 'GANSTER.TECH',
    'de'     => 'TOBIASGANSTER.DE',
    'anmeld' => 'ANMELDUNGEN',
    'support'=> 'SUPPORT',
    'n8n'    => 'AUTOMATIONEN'
);
if (!isset($tabs[$tab])) { $tab = 'start'; }
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Dashboard — VIBE.LINK</title>
<style>
  *{box-sizing:border-box}
  body{background:#050a05;color:#33ff33;font-family:"Courier New",monospace;
       line-height:1.7;padding:20px;margin:0}
  h1{color:#4fd8ff;letter-spacing:5px;font-size:1.4rem;margin:0 0 2px}
  .sub{color:#1f8f2f;font-size:.75rem;letter-spacing:2px;margin-bottom:18px}
  nav{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:26px;
      border-bottom:1px solid #17491f;padding-bottom:12px}
  nav a{color:#1f8f2f;text-decoration:none;border:1px solid #17491f;
        padding:7px 14px;letter-spacing:2px;font-size:.75rem;border-radius:3px}
  nav a:hover{color:#4fd8ff;border-color:#4fd8ff}
  nav a.an{color:#050a05;background:#4fd8ff;border-color:#4fd8ff;font-weight:bold}
  h2{color:#4fd8ff;font-size:.95rem;letter-spacing:2px;margin:28px 0 10px;
     border-bottom:1px solid #1f8f2f;padding-bottom:6px}
  .kacheln{display:flex;flex-wrap:wrap;gap:14px;margin-bottom:8px}
  .kachel{border:1px solid #17491f;border-radius:4px;padding:14px 18px;min-width:150px;flex:1}
  .kachel .zahl{font-size:2.1rem;color:#ffb000;line-height:1.2}
  .kachel .txt{color:#1f8f2f;font-size:.7rem;letter-spacing:2px}
  table{border-collapse:collapse;width:100%;max-width:900px}
  td,th{padding:4px 10px 4px 0;vertical-align:top;text-align:left}
  th{color:#4fd8ff;font-size:.75rem;letter-spacing:1px;border-bottom:1px solid #17491f}
  td.z{color:#ffb000;text-align:right;width:70px}
  td.b{color:#1f8f2f}
  .leer{color:#1f8f2f}
  .mail{color:#ffb000}
  a{color:#4fd8ff}
  .hinweis{color:#1f8f2f;font-size:.75rem;margin-top:30px;line-height:1.6}
  @media(max-width:600px){.kachel{min-width:120px}body{padding:12px}}
</style>
</head>
<body>
<h1>DASHBOARD</h1>
<div class="sub">VIBE.LINK &middot; <?php echo date('d.m.Y H:i'); ?></div>

<nav>
<?php foreach ($tabs as $k => $name): ?>
  <a href="<?php echo $link . $k; ?>" class="<?php echo $k === $tab ? 'an' : ''; ?>"><?php echo $name; ?></a>
<?php endforeach; ?>
</nav>

<?php
/* ---------- Diagramm als SVG, ohne fremde Bibliotheken ----------
   Bewusst selbst gezeichnet: keine Verbindung nach draussen,
   nichts was der Datenschutzerklaerung widerspricht. */
function saeulen($werte, $hoehe = 170) {
    if (!$werte) { echo '<p class="leer">Noch keine Daten.</p>'; return; }
    $max = max($werte); if ($max <= 0) { $max = 1; }
    $n = count($werte);
    $b = 26; $luecke = 6; $links = 44; $unten = 34;
    $breite = $links + $n * ($b + $luecke) + 10;
    echo '<div style="overflow-x:auto"><svg width="' . $breite . '" height="' . ($hoehe + $unten) . '" ';
    echo 'viewBox="0 0 ' . $breite . ' ' . ($hoehe + $unten) . '" role="img">';
    /* Hilfslinien */
    for ($i = 0; $i <= 4; $i++) {
        $y = $hoehe - ($hoehe * $i / 4);
        $wert = (int)round($max * $i / 4);
        echo '<line x1="' . $links . '" y1="' . $y . '" x2="' . ($breite - 6) . '" y2="' . $y . '" stroke="#17491f" stroke-width="1"/>';
        echo '<text x="0" y="' . ($y + 4) . '" fill="#1f8f2f" font-size="10" font-family="Courier New">' . $wert . '</text>';
    }
    $x = $links + 4;
    foreach ($werte as $bez => $w) {
        $h = max(2, (int)round(($w / $max) * $hoehe));
        $y = $hoehe - $h;
        echo '<rect x="' . $x . '" y="' . $y . '" width="' . $b . '" height="' . $h . '" fill="#4fd8ff" opacity="0.85"><title>'
             . htmlspecialchars($bez . ': ' . $w) . '</title></rect>';
        echo '<text x="' . ($x + $b / 2) . '" y="' . ($y - 5) . '" fill="#ffb000" font-size="10" '
             . 'font-family="Courier New" text-anchor="middle">' . $w . '</text>';
        $kurz = substr((string)$bez, -5);
        echo '<text x="' . ($x + $b / 2) . '" y="' . ($hoehe + 16) . '" fill="#1f8f2f" font-size="9" '
             . 'font-family="Courier New" text-anchor="middle" transform="rotate(-40 '
             . ($x + $b / 2) . ' ' . ($hoehe + 16) . ')">' . htmlspecialchars($kurz) . '</text>';
        $x += $b + $luecke;
    }
    echo '</svg></div>';
}

/* Letzte 14 Tage aus einer Tages-Liste holen */
function letzteTage($tage, $anzahl = 14) {
    if (!$tage) { return array(); }
    $k = array_keys($tage);
    $k = array_slice($k, -$anzahl);
    $out = array();
    foreach ($k as $d) { $out[$d] = $tage[$d]; }
    return $out;
}

/* Anmeldungen pro Tag zaehlen */
$regProTag = array();
foreach ($regsEcht as $r) {
    $t = zeitAus($r);
    if ($t) { $d = date('Y-m-d', $t); $regProTag[$d] = (isset($regProTag[$d]) ? $regProTag[$d] : 0) + 1; }
}
ksort($regProTag);
?>

<?php /* ===================== TAB: GESAMT ===================== */ ?>
<?php if ($tab === 'start'): ?>

  <div class="kacheln">
    <div class="kachel"><div class="zahl"><?php echo count($regsEcht); ?></div>
      <div class="txt">ANMELDUNGEN</div></div>
    <div class="kachel"><div class="zahl"><?php echo $neu7; ?></div>
      <div class="txt">DAVON 7 TAGE</div></div>
    <div class="kachel"><div class="zahl"><?php echo number_format($ghInstaller, 0, ',', '.'); ?></div>
      <div class="txt">APP-DOWNLOADS</div></div>
    <div class="kachel"><div class="zahl"><?php echo count($fbs); ?></div>
      <div class="txt">SUPPORT-ANFRAGEN</div></div>
  </div>
  <div class="kacheln">
    <div class="kachel"><div class="zahl"><?php echo number_format($besuchGesamt, 0, ',', '.'); ?></div>
      <div class="txt">AUFRUFE GANSTER.TECH</div></div>
    <div class="kachel"><div class="zahl"><?php
      echo $fremdOk ? number_format((int)$fremd['gesamt'], 0, ',', '.') : '—'; ?></div>
      <div class="txt">AUFRUFE TOBIASGANSTER.DE</div></div>
  </div>

  <h2>&#9656; ANMELDUNGEN PRO TAG</h2>
  <?php saeulen(letzteTage($regProTag, 14)); ?>

  <h2>&#9656; BESUCHER GANSTER.TECH — LETZTE 14 TAGE</h2>
  <?php saeulen(letzteTage($tage, 14)); ?>

<?php endif; ?>

<?php /* ===================== TAB: GANSTER.TECH ===================== */ ?>
<?php if ($tab === 'tech'): ?>

  <div class="kacheln">
    <div class="kachel"><div class="zahl"><?php echo number_format($besuchGesamt, 0, ',', '.'); ?></div>
      <div class="txt">AUFRUFE IM MONAT</div></div>
    <div class="kachel"><div class="zahl"><?php echo count($seiten); ?></div>
      <div class="txt">SEITEN AUFGERUFEN</div></div>
    <div class="kachel"><div class="zahl"><?php echo number_format($ghInstaller, 0, ',', '.'); ?></div>
      <div class="txt">DOWNLOADS</div></div>
  </div>

  <?php if (count($monate) > 1): ?>
  <p>Monat:
  <?php foreach ($monate as $m): ?>
    <a href="<?php echo $link . 'tech&m=' . $m; ?>"><?php echo $m; ?></a>
  <?php endforeach; ?>
  </p>
  <?php endif; ?>

  <h2>&#9656; VERLAUF — LETZTE 14 TAGE</h2>
  <?php saeulen(letzteTage($tage, 14)); ?>

  <h2>&#9656; MEISTBESUCHTE SEITEN</h2>
  <table>
  <?php if (!$seiten): ?><tr><td class="leer">Noch keine Daten.</td></tr><?php endif;
  $max = $seiten ? max($seiten) : 0;
  foreach ($seiten as $s => $n): ?>
    <tr><td class="z"><?php echo $n; ?></td>
        <td class="b"><?php echo balken($n, $max); ?></td>
        <td><?php echo htmlspecialchars($s); ?></td></tr>
  <?php endforeach; ?>
  </table>

  <h2>&#9656; WOHER DIE BESUCHER KOMMEN</h2>
  <table>
  <?php if (!$herkunft): ?><tr><td class="leer">Noch keine Daten.</td></tr><?php endif;
  $max = $herkunft ? max($herkunft) : 0;
  foreach ($herkunft as $h => $n): ?>
    <tr><td class="z"><?php echo $n; ?></td>
        <td class="b"><?php echo balken($n, $max); ?></td>
        <td><?php echo htmlspecialchars($h); ?></td></tr>
  <?php endforeach; ?>
  </table>

  <h2>&#9656; APP-DOWNLOADS JE VERSION</h2>
  <?php if (!$gh): ?>
    <p class="leer">GitHub gerade nicht erreichbar.</p>
  <?php else: ?>
  <table>
    <tr><th>Downloads</th><th></th><th>Version</th><th>Veroeffentlicht</th></tr>
  <?php $max = 0; foreach ($gh as $r) { if ($r['installer'] > $max) { $max = $r['installer']; } }
  foreach ($gh as $r): ?>
    <tr><td class="z"><?php echo $r['installer']; ?></td>
        <td class="b"><?php echo balken($r['installer'], $max, 18); ?></td>
        <td><?php echo htmlspecialchars($r['version']); ?></td>
        <td class="leer"><?php echo htmlspecialchars($r['datum']); ?></td></tr>
  <?php endforeach; ?>
  </table>
  <p class="leer">Inklusive Update-Dateien: <?php echo $ghGesamt; ?> &middot; wird stuendlich aktualisiert</p>
  <?php endif; ?>

<?php endif; ?>

<?php /* ===================== TAB: TOBIASGANSTER.DE ===================== */ ?>
<?php if ($tab === 'de'): ?>

  <?php if (!$fremdOk): ?>
    <p class="leer">Die Zahlen von tobiasganster.de sind gerade nicht abrufbar.<br>
    Pruefen: liegt dort die Datei <strong>zahlen.php</strong>?</p>
  <?php else: ?>
  <div class="kacheln">
    <div class="kachel"><div class="zahl"><?php echo number_format((int)$fremd['gesamt'], 0, ',', '.'); ?></div>
      <div class="txt">AUFRUFE IM MONAT</div></div>
    <div class="kachel"><div class="zahl"><?php echo count((array)$fremd['seiten']); ?></div>
      <div class="txt">SEITEN AUFGERUFEN</div></div>
  </div>

  <h2>&#9656; VERLAUF — LETZTE 14 TAGE</h2>
  <?php saeulen(letzteTage((array)$fremd['tage'], 14)); ?>

  <h2>&#9656; MEISTBESUCHTE SEITEN</h2>
  <table>
  <?php $fs = (array)$fremd['seiten']; arsort($fs); $max = $fs ? max($fs) : 0;
  if (!$fs): ?><tr><td class="leer">Noch keine Daten.</td></tr><?php endif;
  foreach ($fs as $s => $n): ?>
    <tr><td class="z"><?php echo $n; ?></td>
        <td class="b"><?php echo balken($n, $max); ?></td>
        <td><?php echo htmlspecialchars($s); ?></td></tr>
  <?php endforeach; ?>
  </table>

  <h2>&#9656; WOHER DIE BESUCHER KOMMEN</h2>
  <table>
  <?php $fh2 = (array)$fremd['herkunft']; arsort($fh2); $max = $fh2 ? max($fh2) : 0;
  foreach ($fh2 as $h => $n): ?>
    <tr><td class="z"><?php echo $n; ?></td>
        <td class="b"><?php echo balken($n, $max); ?></td>
        <td><?php echo htmlspecialchars($h); ?></td></tr>
  <?php endforeach; ?>
  </table>
  <?php endif; ?>

<?php endif; ?>

<?php /* ===================== TAB: ANMELDUNGEN ===================== */ ?>
<?php if ($tab === 'anmeld'): ?>

  <div class="kacheln">
    <div class="kachel"><div class="zahl"><?php echo count($regsEcht); ?></div>
      <div class="txt">ECHTE ANMELDUNGEN</div></div>
    <div class="kachel"><div class="zahl"><?php echo $neu7; ?></div>
      <div class="txt">LETZTE 7 TAGE</div></div>
    <div class="kachel"><div class="zahl"><?php echo $regsTest; ?></div>
      <div class="txt">TESTEINTRAEGE</div></div>
  </div>

  <h2>&#9656; ANMELDUNGEN PRO TAG</h2>
  <?php saeulen(letzteTage($regProTag, 14)); ?>

  <h2>&#9656; ALLE E-MAIL-ADRESSEN</h2>
  <?php if (!$regsEcht): ?>
    <p class="leer">Noch keine Anmeldungen — oder n8n hat noch nichts geschickt.</p>
  <?php else: ?>
  <table>
    <tr><th>E-Mail</th><th>Wann</th><th>Version</th><th>System</th></tr>
  <?php foreach ($regsEcht as $r):
    $t = zeitAus($r); ?>
    <tr>
      <td class="mail"><?php echo htmlspecialchars(feldSuchen($r, array('email','mail','e-mail'), '—')); ?></td>
      <td class="leer"><?php echo $t ? date('d.m.Y', $t) . ' <span style="opacity:.7">(vor ' . alter($t) . ')</span>' : '—'; ?></td>
      <td><?php echo htmlspecialchars(feldSuchen($r, array('appVersion','version'), '—')); ?></td>
      <td class="leer"><?php echo htmlspecialchars(feldSuchen($r, array('os','system','platform'), '—')); ?></td>
    </tr>
  <?php endforeach; ?>
  </table>
  <p class="hinweis">Zum Kopieren:<br>
  <span class="mail"><?php
    $adr = array();
    foreach ($regsEcht as $r) { $e = feldSuchen($r, array('email','mail','e-mail')); if ($e) { $adr[] = $e; } }
    echo htmlspecialchars(implode(', ', array_unique($adr)));
  ?></span></p>
  <?php endif; ?>

<?php endif; ?>

<?php /* ===================== TAB: SUPPORT ===================== */ ?>
<?php if ($tab === 'support'): ?>

  <div class="kacheln">
    <div class="kachel"><div class="zahl"><?php echo count($fbs); ?></div>
      <div class="txt">ANFRAGEN GESAMT</div></div>
    <div class="kachel"><div class="zahl"><?php
      $neuFb = 0; foreach ($fbs as $f) { if (zeitAus($f) > time() - 7 * 86400) { $neuFb++; } }
      echo $neuFb; ?></div>
      <div class="txt">LETZTE 7 TAGE</div></div>
  </div>

  <h2>&#9656; ALLE ANFRAGEN — NEUESTE ZUERST</h2>
  <?php if (!$fbs): ?>
    <p class="leer">Noch keine Anfragen. Gut oder schlecht — je nachdem. :)</p>
  <?php else: ?>
  <?php foreach ($fbs as $f): $t = zeitAus($f); ?>
    <div style="border:1px solid #17491f;border-radius:4px;padding:12px 16px;margin-bottom:12px;max-width:900px">
      <div class="leer" style="font-size:.75rem;margin-bottom:6px">
        <?php echo $t ? date('d.m.Y H:i', $t) . ' &middot; vor ' . alter($t) : 'ohne Datum'; ?>
        &middot; <span class="mail"><?php echo htmlspecialchars(feldSuchen($f, array('email','mail','absender'), 'keine Adresse')); ?></span>
      </div>
      <div><?php echo nl2br(htmlspecialchars(feldSuchen($f, array('nachricht','message','text','feedback','beschreibung'), '(kein Text)'))); ?></div>
    </div>
  <?php endforeach; ?>
  <?php endif; ?>

<?php endif; ?>

<?php /* ===================== TAB: AUTOMATIONEN (n8n) ===================== */ ?>
<?php if ($tab === 'n8n'):
  $wf   = isset($n8n['workflows'])  && is_array($n8n['workflows'])  ? $n8n['workflows']  : array();
  $exe  = isset($n8n['ausfuehrungen']) && is_array($n8n['ausfuehrungen']) ? $n8n['ausfuehrungen'] : array();

  /* Ausfuehrungen je Workflow zusammenzaehlen */
  $stat = array();
  foreach ($exe as $e) {
    $id = (string)feldSuchen($e, array('workflowId','workflow_id'), '?');
    if (!isset($stat[$id])) { $stat[$id] = array('ok' => 0, 'fehler' => 0, 'letzte' => 0, 'letzterFehler' => 0); }
    $status = strtolower((string)feldSuchen($e, array('status'), ''));
    $t = zeitAus($e);
    if ($status === 'error' || $status === 'crashed' || $status === 'failed') {
      $stat[$id]['fehler']++;
      if ($t > $stat[$id]['letzterFehler']) { $stat[$id]['letzterFehler'] = $t; }
    } else {
      $stat[$id]['ok']++;
    }
    if ($t > $stat[$id]['letzte']) { $stat[$id]['letzte'] = $t; }
  }

  $aktiv = 0; $mitFehler = 0;
  foreach ($wf as $w) {
    if (!empty($w['active'])) { $aktiv++; }
    $id = (string)feldSuchen($w, array('id'), '?');
    if (isset($stat[$id]) && $stat[$id]['fehler'] > 0) { $mitFehler++; }
  }
  $exeOk = 0; $exeFehler = 0;
  foreach ($stat as $s) { $exeOk += $s['ok']; $exeFehler += $s['fehler']; }
  $quote = ($exeOk + $exeFehler) > 0 ? round($exeFehler / ($exeOk + $exeFehler) * 100, 1) : 0;
?>

  <div class="kacheln">
    <div class="kachel"><div class="zahl"><?php echo $aktiv; ?></div>
      <div class="txt">AKTIVE WORKFLOWS</div></div>
    <div class="kachel"><div class="zahl" style="color:<?php echo $mitFehler ? '#ff5555' : '#33ff33'; ?>"><?php echo $mitFehler; ?></div>
      <div class="txt">MIT FEHLERN</div></div>
    <div class="kachel"><div class="zahl"><?php echo $exeOk; ?></div>
      <div class="txt">LAEUFE OK</div></div>
    <div class="kachel"><div class="zahl" style="color:<?php echo $quote > 10 ? '#ff5555' : '#ffb000'; ?>"><?php echo $quote; ?>%</div>
      <div class="txt">FEHLERQUOTE</div></div>
  </div>

  <h2>&#9656; DIE WICHTIGEN — LAUFEN SIE?</h2>
  <?php
  $wichtig = array(
    'jtE6IeW0GmDjGlha' => 'App-Registrierungen — schreibt Anmeldungen in die Tabelle und meldet sie per Telegram',
    'my9Mcft4NvHd7qBF' => 'App-Feedback — nimmt Support-Anfragen an und schickt dir eine E-Mail'
  );
  if (!$wf): ?>
    <p class="leer">n8n hat noch keine Workflow-Daten geliefert.</p>
  <?php else: ?>
  <table>
    <tr><th>Zustand</th><th>Workflow</th><th>Letzter Lauf</th><th>OK</th><th>Fehler</th></tr>
  <?php foreach ($wichtig as $id => $zweck):
    $treffer = null;
    foreach ($wf as $w) { if ((string)feldSuchen($w, array('id')) === $id) { $treffer = $w; break; } }
    $s = isset($stat[$id]) ? $stat[$id] : array('ok'=>0,'fehler'=>0,'letzte'=>0);
    $an = $treffer && !empty($treffer['active']);
    $gut = $an && $s['fehler'] === 0;
  ?>
    <tr>
      <td style="color:<?php echo $gut ? '#33ff33' : ($an ? '#ffb000' : '#ff5555'); ?>">
        <?php echo $gut ? 'LAEUFT' : ($an ? 'FEHLER' : 'AUS'); ?></td>
      <td><?php echo $treffer ? htmlspecialchars(feldSuchen($treffer, array('name'), $id)) : $id; ?><br>
          <span class="leer" style="font-size:.75rem"><?php echo htmlspecialchars($zweck); ?></span></td>
      <td class="leer"><?php echo $s['letzte'] ? 'vor ' . alter($s['letzte']) : 'nie'; ?></td>
      <td class="z"><?php echo $s['ok']; ?></td>
      <td class="z" style="color:<?php echo $s['fehler'] ? '#ff5555' : '#1f8f2f'; ?>"><?php echo $s['fehler']; ?></td>
    </tr>
  <?php endforeach; ?>
  </table>
  <?php endif; ?>

  <h2>&#9656; ALLE AKTIVEN WORKFLOWS</h2>
  <?php if (!$wf): ?>
    <p class="leer">Keine Daten.</p>
  <?php else: ?>
  <table>
    <tr><th>Zustand</th><th>Name</th><th>Letzter Lauf</th><th>OK</th><th>Fehler</th></tr>
  <?php
  usort($wf, function ($a, $b) { return (int)!empty($b['active']) - (int)!empty($a['active']); });
  foreach ($wf as $w):
    if (empty($w['active'])) { continue; }
    $id = (string)feldSuchen($w, array('id'), '?');
    $s  = isset($stat[$id]) ? $stat[$id] : array('ok'=>0,'fehler'=>0,'letzte'=>0);
  ?>
    <tr>
      <td style="color:<?php echo $s['fehler'] ? '#ff5555' : '#33ff33'; ?>"><?php echo $s['fehler'] ? 'FEHLER' : 'OK'; ?></td>
      <td><?php echo htmlspecialchars(feldSuchen($w, array('name'), $id)); ?></td>
      <td class="leer"><?php echo $s['letzte'] ? 'vor ' . alter($s['letzte']) : 'nie'; ?></td>
      <td class="z"><?php echo $s['ok']; ?></td>
      <td class="z" style="color:<?php echo $s['fehler'] ? '#ff5555' : '#1f8f2f'; ?>"><?php echo $s['fehler']; ?></td>
    </tr>
  <?php endforeach; ?>
  </table>
  <p class="hinweis">Grundlage sind die letzten Laeufe, die n8n mitgeschickt hat.
  „nie" heisst nur: in diesem Zeitraum kein Lauf — bei Webhook-Workflows ist das normal,
  wenn sich niemand angemeldet hat.</p>
  <?php endif; ?>

<?php endif; ?>

<p class="hinweis">
  Anmeldungen und Support kommen aus n8n &middot; zuletzt geliefert:
  <?php echo $n8n['_aktualisiert'] ? date('d.m.Y H:i', strtotime($n8n['_aktualisiert'])) : 'noch nie'; ?><br>
  Downloads sind echte Zahlen von GitHub &middot; Besucherzahlen aus dem eigenen Zaehler.<br>
  Gespeichert werden nur Datum, Stunde, Seitenname und Herkunfts-Domain — keine IP, keine Cookies.
</p>
</body>
</html>

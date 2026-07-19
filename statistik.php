<?php
/*
  VIBE.LINK — Statistik-Uebersicht
  Aufruf: https://tobiasganster.de/statistik.php?key=DEIN-SCHLUESSEL
  Den Schluessel unten aendern, wenn du willst.
*/
$SCHLUESSEL = 'vl-neon-racer-4471';

if (!isset($_GET['key']) || $_GET['key'] !== $SCHLUESSEL) {
    header('HTTP/1.1 403 Forbidden');
    exit('Kein Zugriff.');
}

$ordner = __DIR__ . '/../vibelink-stats';
$monat  = isset($_GET['m']) ? preg_replace('/[^0-9\-]/', '', $_GET['m']) : date('Y-m');
$datei  = $ordner . '/' . $monat . '.csv';

$seiten = array(); $tage = array(); $herkunft = array(); $gesamt = 0;

if (is_file($datei)) {
    $fh = fopen($datei, 'r');
    while (($z = fgets($fh)) !== false) {
        $t = explode(';', trim($z));
        if (count($t) < 4) { continue; }
        $gesamt++;
        $tage[$t[0]]       = (isset($tage[$t[0]])       ? $tage[$t[0]]       : 0) + 1;
        $seiten[$t[2]]     = (isset($seiten[$t[2]])     ? $seiten[$t[2]]     : 0) + 1;
        $herkunft[$t[3]]   = (isset($herkunft[$t[3]])   ? $herkunft[$t[3]]   : 0) + 1;
    }
    fclose($fh);
}
arsort($seiten); arsort($herkunft); ksort($tage);

// verfuegbare Monate
$monate = array();
if (is_dir($ordner)) {
    foreach (scandir($ordner) as $f) {
        if (preg_match('/^(\d{4}-\d{2})\.csv$/', $f, $m)) { $monate[] = $m[1]; }
    }
    rsort($monate);
}
/*
  Holt die echten Download-Zahlen von GitHub (Releases-Assets).
  Wird 1x pro Stunde zwischengespeichert, damit GitHub nicht bremst.
*/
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
            CURLOPT_USERAGENT      => 'vibelink-statistik',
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
            'version'   => isset($r['tag_name']) ? $r['tag_name'] : '?',
            'datum'     => isset($r['published_at']) ? substr($r['published_at'], 0, 10) : '',
            'gesamt'    => $summe,
            'installer' => $installer
        );
    }
    @file_put_contents($cache, json_encode($liste));
    return $liste;
}

function balken($wert, $max) {
    $n = $max > 0 ? (int)round(($wert / $max) * 30) : 0;
    return str_repeat('█', max($n, 1));
}
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Statistik — VIBE.LINK</title>
<style>
  body { background:#050a05; color:#33ff33; font-family:"Courier New",monospace;
         line-height:1.7; padding:26px; }
  h1 { color:#4fd8ff; letter-spacing:4px; font-size:1.5rem; margin-bottom:4px; }
  .sub { color:#1f8f2f; font-size:0.8rem; letter-spacing:2px; margin-bottom:26px; }
  h2 { color:#4fd8ff; font-size:1rem; letter-spacing:2px; margin:30px 0 10px;
       border-bottom:1px solid #1f8f2f; padding-bottom:6px; }
  table { border-collapse:collapse; width:100%; max-width:760px; }
  td { padding:3px 10px 3px 0; vertical-align:top; }
  td.z { color:#ffb000; text-align:right; width:70px; }
  td.b { color:#1f8f2f; }
  .gross { font-size:2.4rem; color:#ffb000; }
  a { color:#4fd8ff; }
  .leer { color:#1f8f2f; }
</style>
</head>
<body>
<h1>STATISTIK</h1>
<div class="sub">VIBE.LINK · MONAT <?php echo htmlspecialchars($monat); ?></div>

<div class="gross"><?php echo number_format($gesamt, 0, ',', '.'); ?></div>
<div class="sub">SEITENAUFRUFE GESAMT</div>

<?php if (count($monate) > 1): ?>
<div>Monat wählen:
<?php foreach ($monate as $m): ?>
  <a href="?key=<?php echo urlencode($SCHLUESSEL); ?>&m=<?php echo $m; ?>"><?php echo $m; ?></a>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php
$gh = githubDownloads($ordner);
$ghInstaller = 0; $ghGesamt = 0;
foreach ($gh as $r) { $ghInstaller += $r['installer']; $ghGesamt += $r['gesamt']; }
?>
<h2>▸ APP-DOWNLOADS (ECHTZAHLEN VON GITHUB)</h2>
<?php if (!$gh): ?>
  <p class="leer">GitHub gerade nicht erreichbar — Zahlen werden beim nächsten Aufruf geholt.</p>
<?php else: ?>
<div class="gross"><?php echo number_format($ghInstaller, 0, ',', '.'); ?></div>
<div class="sub">INSTALLER HERUNTERGELADEN (ALLE VERSIONEN)</div>
<table>
<?php $max = 0; foreach ($gh as $r) { if ($r['installer'] > $max) { $max = $r['installer']; } }
foreach ($gh as $r): ?>
  <tr><td class="z"><?php echo $r['installer']; ?></td>
      <td class="b"><?php echo balken($r['installer'], $max); ?></td>
      <td><?php echo htmlspecialchars($r['version']); ?>
          <span style="color:#1f8f2f">· <?php echo htmlspecialchars($r['datum']); ?></span></td></tr>
<?php endforeach; ?>
</table>
<p style="color:#1f8f2f;font-size:0.8rem">
  Gesamt inkl. Update-Dateien: <?php echo $ghGesamt; ?> · Aktualisiert sich stündlich
</p>
<?php endif; ?>

<h2>▸ SEITEN</h2>
<table>
<?php if (!$seiten): ?><tr><td class="leer">Noch keine Daten.</td></tr><?php endif;
$max = $seiten ? max($seiten) : 0;
foreach ($seiten as $s => $n): ?>
  <tr><td class="z"><?php echo $n; ?></td>
      <td class="b"><?php echo balken($n, $max); ?></td>
      <td><?php echo htmlspecialchars($s); ?></td></tr>
<?php endforeach; ?>
</table>

<h2>▸ VERLAUF (TAGE)</h2>
<table>
<?php $max = $tage ? max($tage) : 0;
foreach ($tage as $t => $n): ?>
  <tr><td class="z"><?php echo $n; ?></td>
      <td class="b"><?php echo balken($n, $max); ?></td>
      <td><?php echo htmlspecialchars($t); ?></td></tr>
<?php endforeach; ?>
</table>

<h2>▸ WOHER KOMMEN DIE BESUCHER</h2>
<table>
<?php $max = $herkunft ? max($herkunft) : 0;
foreach ($herkunft as $h => $n): ?>
  <tr><td class="z"><?php echo $n; ?></td>
      <td class="b"><?php echo balken($n, $max); ?></td>
      <td><?php echo htmlspecialchars($h); ?></td></tr>
<?php endforeach; ?>
</table>

<p style="margin-top:34px;color:#1f8f2f;font-size:0.8rem">
  Gespeichert werden nur Datum, Stunde, Seitenname und Herkunfts-Domain.<br>
  Keine IP-Adressen, keine Cookies, keine Nutzerkennung — daher einwilligungsfrei.
</p>
</body>
</html>

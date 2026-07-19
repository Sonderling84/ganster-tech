<?php
/*
  VIBE.LINK — Daten-Empfang
  ---------------------------------------------------------------
  Nimmt Meldungen aus n8n entgegen und legt sie als Datei ab,
  damit das Dashboard sie anzeigen kann.

  Warum so herum?
  Der Webserver braucht dadurch KEINEN Zugang zu n8n. Es liegt also
  kein n8n-Schluessel im Web herum. Nur n8n kennt das Geheimwort.

  ZWEI BETRIEBSARTEN:

  1) Einzelmeldung anhaengen (wird bei jeder Anmeldung/Anfrage
     sofort von n8n aufgerufen):
       POST /daten-empfang.php?art=registrierung
       POST /daten-empfang.php?art=feedback
       Body = der Datensatz selbst

  2) Alles auf einmal ersetzen (fuer einen spaeteren Sammel-Workflow,
     z.B. mit der Workflow-Uebersicht):
       POST /daten-empfang.php
       Body = { "registrierungen":[...], "feedback":[...],
                "workflows":[...], "ausfuehrungen":[...] }

  Immer mit Kopfzeile:  X-Vibelink-Key: <GEHEIMWORT>
  ---------------------------------------------------------------
*/

$GEHEIMWORT = 'vl-push-2026-Kj7xQ2';   // muss identisch in n8n stehen
$MAX_EINTRAEGE = 500;                  // damit die Datei nicht endlos waechst

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('HTTP/1.1 405 Method Not Allowed');
    exit(json_encode(array('ok' => false, 'fehler' => 'Nur POST')));
}

$kopf = isset($_SERVER['HTTP_X_VIBELINK_KEY']) ? $_SERVER['HTTP_X_VIBELINK_KEY'] : '';
if (!hash_equals($GEHEIMWORT, (string)$kopf)) {
    header('HTTP/1.1 403 Forbidden');
    exit(json_encode(array('ok' => false, 'fehler' => 'Kein Zugriff')));
}

$roh = file_get_contents('php://input');
if (strlen($roh) > 2000000) {
    header('HTTP/1.1 413 Payload Too Large');
    exit(json_encode(array('ok' => false, 'fehler' => 'Zu gross')));
}
$eingang = json_decode($roh, true);
if (!is_array($eingang)) {
    header('HTTP/1.1 400 Bad Request');
    exit(json_encode(array('ok' => false, 'fehler' => 'Kein gueltiges JSON')));
}

$ordner = __DIR__ . '/../vibelink-stats';
if (!is_dir($ordner)) { @mkdir($ordner, 0755, true); }
$ziel = $ordner . '/n8n-daten.json';

/* Bestand laden */
$daten = array('registrierungen' => array(), 'feedback' => array(),
               'workflows' => array(), 'ausfuehrungen' => array());
if (is_file($ziel)) {
    $alt = json_decode(@file_get_contents($ziel), true);
    if (is_array($alt)) { $daten = array_merge($daten, $alt); }
}

$art = isset($_GET['art']) ? preg_replace('/[^a-z]/', '', $_GET['art']) : '';

if ($art === 'registrierung' || $art === 'feedback') {
    /* --- Betriebsart 1: einzelnen Datensatz anhaengen --- */
    $schluessel = ($art === 'registrierung') ? 'registrierungen' : 'feedback';
    if (!isset($daten[$schluessel]) || !is_array($daten[$schluessel])) {
        $daten[$schluessel] = array();
    }
    if (!isset($eingang['empfangenAm'])) { $eingang['empfangenAm'] = date('c'); }
    $daten[$schluessel][] = $eingang;
    if (count($daten[$schluessel]) > $MAX_EINTRAEGE) {
        $daten[$schluessel] = array_slice($daten[$schluessel], -$MAX_EINTRAEGE);
    }
    $antwort = array('ok' => true, 'art' => $art, 'anzahl' => count($daten[$schluessel]));
} else {
    /* --- Betriebsart 2: Bereiche komplett ersetzen --- */
    foreach (array('registrierungen', 'feedback', 'workflows', 'ausfuehrungen') as $k) {
        if (isset($eingang[$k]) && is_array($eingang[$k])) { $daten[$k] = $eingang[$k]; }
    }
    $antwort = array(
        'ok'              => true,
        'art'             => 'sammel',
        'registrierungen' => count($daten['registrierungen']),
        'feedback'        => count($daten['feedback']),
        'workflows'       => count($daten['workflows'])
    );
}

$daten['_aktualisiert'] = date('c');

$temp = $ziel . '.tmp';
if (@file_put_contents($temp, json_encode($daten, JSON_UNESCAPED_UNICODE)) === false) {
    header('HTTP/1.1 500 Internal Server Error');
    exit(json_encode(array('ok' => false, 'fehler' => 'Schreiben fehlgeschlagen')));
}
@rename($temp, $ziel);   // erst umbenennen = nie eine halbe Datei

$antwort['zeit'] = $daten['_aktualisiert'];
echo json_encode($antwort);

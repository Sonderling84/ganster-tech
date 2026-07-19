<?php
/*
  VIBE.LINK — Daten-Empfang
  ---------------------------------------------------------------
  Nimmt die Zahlen aus n8n entgegen und legt sie als Datei ab.
  n8n schickt sie regelmaessig per POST hierher.

  Warum so herum?
  Der Webserver braucht dadurch KEINEN Zugang zu n8n. Es liegt also
  kein n8n-Schluessel im Web herum. Nur n8n kennt das Geheimwort,
  und das steht ausschliesslich in n8n.

  Aufruf durch n8n:
    POST https://ganster.tech/daten-empfang.php
    Header:  X-Vibelink-Key: <GEHEIMWORT>
    Body:    { "registrierungen": [...], "feedback": [...] }
  ---------------------------------------------------------------
*/

$GEHEIMWORT = 'vl-push-2026-Kj7xQ2';   // muss identisch in n8n stehen

header('Content-Type: application/json; charset=utf-8');

// --- 1. Nur POST erlaubt -------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('HTTP/1.1 405 Method Not Allowed');
    exit(json_encode(array('ok' => false, 'fehler' => 'Nur POST')));
}

// --- 2. Geheimwort pruefen ----------------------------------------------
$kopf = '';
foreach (array('HTTP_X_VIBELINK_KEY', 'HTTP_X_VIBELINK_KEY_') as $k) {
    if (!empty($_SERVER[$k])) { $kopf = $_SERVER[$k]; break; }
}
if (!hash_equals($GEHEIMWORT, (string)$kopf)) {
    header('HTTP/1.1 403 Forbidden');
    exit(json_encode(array('ok' => false, 'fehler' => 'Kein Zugriff')));
}

// --- 3. Inhalt einlesen --------------------------------------------------
$roh = file_get_contents('php://input');
if (strlen($roh) > 2000000) {
    header('HTTP/1.1 413 Payload Too Large');
    exit(json_encode(array('ok' => false, 'fehler' => 'Zu gross')));
}
$daten = json_decode($roh, true);
if (!is_array($daten)) {
    header('HTTP/1.1 400 Bad Request');
    exit(json_encode(array('ok' => false, 'fehler' => 'Kein gueltiges JSON')));
}

// --- 4. Ablegen — ausserhalb des Webroots, nicht abrufbar ---------------
$ordner = __DIR__ . '/../vibelink-stats';
if (!is_dir($ordner)) { @mkdir($ordner, 0755, true); }

$daten['_aktualisiert'] = date('c');

$ziel = $ordner . '/n8n-daten.json';
$temp = $ziel . '.tmp';
if (@file_put_contents($temp, json_encode($daten, JSON_UNESCAPED_UNICODE)) === false) {
    header('HTTP/1.1 500 Internal Server Error');
    exit(json_encode(array('ok' => false, 'fehler' => 'Schreiben fehlgeschlagen')));
}
@rename($temp, $ziel);   // erst umbenennen = nie eine halbe Datei

echo json_encode(array(
    'ok'              => true,
    'registrierungen' => isset($daten['registrierungen']) ? count($daten['registrierungen']) : 0,
    'feedback'        => isset($daten['feedback'])        ? count($daten['feedback'])        : 0,
    'zeit'            => $daten['_aktualisiert']
));

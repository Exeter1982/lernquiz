<?php
// Erinnerungsmails verschicken. Einmal pro Stunde aufrufen, z. B. über „Geplante Aufgaben“ im Netcup-Webhosting.
//   Kommandozeile:  php cron.php
//   Web-Aufruf:     cron.php?schluessel=…   (den vollständigen Link zeigt der Admin-Bereich unter „Übersicht“)
// Ohne gültigen Schlüssel passiert über das Web nichts.
require __DIR__ . '/inc/app.php';

header('Content-Type: text/plain; charset=utf-8');
if (PHP_SAPI !== 'cli') {
    $k = $_GET['schluessel'] ?? '';
    if (!is_string($k) || $k === '' || !hash_equals(lq_cron_schluessel(), $k)) {
        http_response_code(403);
        echo "Kein Zugriff.\n";
        exit;
    }
}
lq_schema_aktualisieren();
$r = lq_erinnerungen_senden();
lq_einstellung_setzen('cron_letzter_lauf', lq_jetzt());
lq_einstellung_setzen('cron_letztes_ergebnis', json_encode($r));
printf(
    "OK %s: %d verschickt, %d geprüft, %d mit Tagesziel erreicht, %d pausiert, %d Fehler\n",
    lq_jetzt(), $r['gesendet'], $r['geprueft'], $r['ziel_erreicht'], $r['pausiert'], $r['fehler']
);

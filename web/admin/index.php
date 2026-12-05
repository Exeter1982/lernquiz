<?php
require __DIR__ . '/../inc/app.php';

$u = lq_admin_noetig();

if (lq_ist_post()) {
    lq_csrf_pruefen();
    if (($_POST['aktion'] ?? '') === 'einstellungen') {
        lq_einstellung_setzen('entwuerfe_sichtbar', !empty($_POST['entwuerfe']) ? '1' : '0');
        lq_meldung('Einstellung gespeichert.');
    }
    lq_weiter(lq_url('admin/'));
}

// Kennzahlen
$nutzer = lq_abfrage("SELECT
    SUM(passwort IS NOT NULL AND gesperrt = 0) AS aktiv,
    SUM(passwort IS NULL AND gesperrt = 0) AS eingeladen,
    SUM(gesperrt = 1) AS gesperrt
    FROM nutzer WHERE rolle = 'nutzer'")->fetch();
$offeneMeldungen = (int)lq_abfrage('SELECT COUNT(*) FROM meldungen WHERE erledigt IS NULL')->fetchColumn();
$offeneVorschlaege = (int)lq_abfrage("SELECT COUNT(*) FROM vorschlaege WHERE status = 'offen'")->fetchColumn();

$freigaben = lq_freigaben();
$proFach = [];
foreach (lq_faecher() as $f) {
    $proFach[$f] = ['entwurf' => 0, 'geprueft' => 0, 'verworfen' => 0];
}
foreach (lq_fragen_daten()['fragen'] as $q) {
    $s = lq_status($q, $freigaben);
    if (isset($proFach[$q['teilbereich']][$s])) {
        $proFach[$q['teilbereich']][$s]++;
    }
}
$nutzerProFach = [];
foreach (lq_abfrage("SELECT nf.fach, COUNT(*) AS n FROM nutzer_faecher nf JOIN nutzer n ON n.id = nf.nutzer_id WHERE n.gesperrt = 0 GROUP BY nf.fach")->fetchAll() as $r) {
    $nutzerProFach[$r['fach']] = (int)$r['n'];
}
$prueferProFach = [];
foreach (lq_abfrage("SELECT pf.fach, COUNT(*) AS n FROM pruefer_faecher pf JOIN nutzer n ON n.id = pf.nutzer_id WHERE n.gesperrt = 0 GROUP BY pf.fach")->fetchAll() as $r) {
    $prueferProFach[$r['fach']] = (int)$r['n'];
}
$stand = lq_fragen_daten()['stand'] ?? '';
// Lernkatalog: wie viele abfragbare Nummern haben mindestens eine nicht verworfene Frage?
$katAbdeckung = [];
foreach (lq_fragen_daten()['kataloge'] ?? [] as $fach => $kat) {
    $abfragbar = [];
    foreach ($kat['eintraege'] ?? [] as $e) {
        if (($e['mc'] ?? true) !== false) {
            $abfragbar[(string)$e['nr']] = false;
        }
    }
    foreach (lq_fragen_daten()['fragen'] as $q) {
        if ($q['teilbereich'] === $fach && lq_status($q, $freigaben) !== 'verworfen') {
            foreach ($q['katalog'] ?? [] as $nr) {
                if (isset($abfragbar[(string)$nr])) {
                    $abfragbar[(string)$nr] = true;
                }
            }
        }
    }
    $katAbdeckung[$fach] = count(array_filter($abfragbar)) . ' von ' . count($abfragbar);
}
$installOffen = (string)lq_config()['install_schluessel'] !== '';

// Erinnerungsmails
$mailMoeglich = lq_mail_moeglich();
$basisUrl = trim((string)lq_config()['basis_url']);
if ($basisUrl === '' && lq_einstellung('basis_url_gemerkt') !== lq_absolut('')) {
    lq_einstellung_setzen('basis_url_gemerkt', lq_absolut(''));
}
$mitErinnerung = (int)lq_abfrage('SELECT COUNT(*) FROM erinnerung e JOIN nutzer n ON n.id = e.nutzer_id WHERE e.aktiv = 1 AND n.gesperrt = 0')->fetchColumn();
$cronLauf = lq_einstellung('cron_letzter_lauf');
$cronErgebnis = json_decode(lq_einstellung('cron_letztes_ergebnis', '{}'), true) ?: [];
$cronUrl = lq_absolut('cron.php?schluessel=' . lq_cron_schluessel());
$gruppe = lq_gruppenziel();

lq_kopf('Admin', $u, 'admin/', ['breit' => true]);
?>
<h1>Übersicht</h1>
<?php if ($installOffen): ?>
  <div class="hinweis">Die Einrichtung ist noch offen: Setze <code>install_schluessel</code> in <code>inc/config.php</code> auf <code>''</code>.</div>
<?php endif; ?>
<div class="kacheln">
  <a class="kachel" href="nutzer.php"><b><?= (int)$nutzer['aktiv'] ?></b><span>aktive Nutzer</span></a>
  <a class="kachel" href="nutzer.php"><b><?= (int)$nutzer['eingeladen'] ?></b><span>eingeladen, noch kein Passwort</span></a>
  <a class="kachel" href="nutzer.php"><b><?= (int)$nutzer['gesperrt'] ?></b><span>gesperrt</span></a>
  <a class="kachel" href="meldungen.php"><b><?= $offeneMeldungen ?></b><span>offene Meldungen</span></a>
  <a class="kachel" href="vorschlaege.php"><b><?= $offeneVorschlaege ?></b><span>offene Fragenvorschläge</span></a>
</div>

<section class="card">
  <h2>Fragen nach Fach</h2>
  <div class="tabellenrahmen"><table class="tabelle">
    <thead><tr><th>Fach</th><th class="zahl">Entwurf</th><th class="zahl">Freigegeben</th><th class="zahl">Verworfen</th><th class="zahl">Lernkatalog</th><th class="zahl">Nutzer</th><th class="zahl">Prüfer</th></tr></thead>
    <tbody>
    <?php foreach ($proFach as $fach => $z): ?>
      <tr>
        <td><a href="fragen.php?fach=<?= urlencode($fach) ?>"><?= h($fach) ?></a></td>
        <td class="zahl"><?= $z['entwurf'] ? '<a href="fragen.php?fach=' . urlencode($fach) . '&amp;status=entwurf">' . $z['entwurf'] . '</a>' : 0 ?></td>
        <td class="zahl"><?= $z['geprueft'] ?></td>
        <td class="zahl"><?= $z['verworfen'] ?></td>
        <td class="zahl"><?= isset($katAbdeckung[$fach]) ? '<a href="fragen.php?fach=' . urlencode($fach) . '&amp;katalog=ja" title="Katalognummern mit Fragen">' . h($katAbdeckung[$fach]) . '</a>' : '–' ?></td>
        <td class="zahl"><?= $nutzerProFach[$fach] ?? 0 ?></td>
        <td class="zahl"><?= $prueferProFach[$fach] ?? 0 ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="kleintext">Fragenstand: <?= $stand ? h(lq_datum($stand)) : 'noch keine Fragendatei hochgeladen' ?>. Lernkatalog: Nummern des Fragenkatalogs, zu denen es Fragen gibt (ohne nicht abfragbare Nummern). Prüfer setzt du unter <a href="nutzer.php">Nutzer</a> ein.</p>
</section>

<section class="card">
  <h2>Erinnerungsmails</h2>
  <div class="kacheln">
    <div class="kachel"><b><?= $mailMoeglich ? 'an' : 'aus' ?></b><span>Mailversand (<code>mail_aktiv</code>)</span></div>
    <div class="kachel"><b><?= $mitErinnerung ?></b><span>Nutzer mit Erinnerung</span></div>
    <div class="kachel"><b><?= $cronLauf ? h(lq_datum($cronLauf)) : 'nie' ?></b><span>letzter stündlicher Lauf<?= $cronErgebnis ? ' · ' . (int)($cronErgebnis['gesendet'] ?? 0) . ' verschickt' : '' ?></span></div>
  </div>
  <?php if (!$mailMoeglich): ?>
    <p class="hinweis" style="margin-top:12px">Der Mailversand ist aus. In <code>inc/config.php</code> auf dem Webspace <code>'mail_aktiv' => true</code> setzen und unter <code>mail_absender</code> eine Adresse deiner Domain eintragen.</p>
  <?php endif; ?>
  <?php if ($basisUrl === ''): ?>
    <p class="kleintext" style="margin-top:12px">Tipp: Trag in <code>inc/config.php</code> <code>basis_url</code> ein. Bis dahin nehmen die Mails die Adresse, unter der du diese Seite gerade siehst.</p>
  <?php endif; ?>
  <details style="margin-top:12px">
    <summary>Stündlichen Lauf einrichten (Netcup)</summary>
    <ol class="kleintext regeln">
      <li>Im Netcup-Kundenbereich das Webhosting öffnen, dann „Geplante Aufgaben“ (Cronjobs).</li>
      <li>Neue Aufgabe: <b>URL abrufen</b>, Zeitplan <b>stündlich</b> (Cron: <code>5 * * * *</code>).</li>
      <li>Als URL diesen Link eintragen. Er enthält einen geheimen Schlüssel: nicht weitergeben.</li>
    </ol>
    <div class="zeile"><input type="text" id="cronUrl" readonly value="<?= h($cronUrl) ?>" aria-label="Link für den stündlichen Lauf" style="flex:1 1 20em">
      <button type="button" class="btn klein zweit" data-kopieren="cronUrl">Kopieren</button></div>
    <p class="kleintext">Alternativ „PHP-Skript ausführen“ mit dem Pfad zu <code>cron.php</code>, dann ohne Schlüssel. Wer seine Uhrzeit verpasst (z. B. weil ein Lauf ausfällt), bekommt die Mail bis zu <?= LQ_ERINNERUNG_NACHHOLEN ?> Stunden später.</p>
  </details>
</section>

<section class="card">
  <h2>Gruppenziel dieser Woche</h2>
  <p><?= number_format($gruppe['stand'], 0, ',', '.') ?> von <?= number_format($gruppe['ziel'], 0, ',', '.') ?> Fragen<?= $gruppe['geschafft'] ? ' · ✅ geschafft' : '' ?> · <?= $gruppe['dabei'] ?> <?= $gruppe['dabei'] === 1 ? 'Person' : 'Personen' ?> diese Woche dabei</p>
  <p class="kleintext">Alle machen automatisch mit. Wer diese Woche anfängt zu lernen, zählt mit seinem Tagesziel an <?= LQ_TEAM_TAGE ?> Tagen (bei spätem Einstieg an so vielen Tagen, wie die Woche noch hat). Einmal geschafft, bleibt die Woche geschafft.</p>
</section>

<section class="card">
  <h2>Einstellungen</h2>
  <form method="post">
    <?= lq_csrf_feld() ?>
    <input type="hidden" name="aktion" value="einstellungen">
    <label class="wahl"><input type="checkbox" name="entwuerfe" value="1"<?= lq_entwuerfe_sichtbar() ? ' checked' : '' ?>>
      <span><b>Entwürfe für Nutzer sichtbar</b><br><span class="kleintext">An: Nutzer sehen auch ungeprüfte Fragen (mit Hinweis „Entwurf“). Aus: nur von dir freigegebene Fragen.</span></span></label>
    <button class="btn" type="submit">Speichern</button>
  </form>
</section>

<section class="card">
  <h2>Freigaben sichern</h2>
  <p class="kleintext">Lädt alle deine Freigaben als JSON-Datei herunter. Mit <code>werkzeuge/uebernehme_freigaben.py</code> lassen sie sich ins Repository übernehmen.</p>
  <a class="btn zweit" href="export.php">Freigaben herunterladen</a>
</section>
<?php lq_fuss(['assets/admin.js?v=1']);

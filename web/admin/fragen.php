<?php
// Fragen prüfen und freigeben. Eine Freigabe gilt für genau eine Version einer Frage.
require __DIR__ . '/../inc/app.php';

$admin = lq_admin_noetig();
$faecher = lq_faecher();
$alle = lq_fragen_daten()['fragen'];

$fach = (string)($_GET['fach'] ?? '');
$einheit = (string)($_GET['einheit'] ?? '');
$statusFilter = (string)($_GET['status'] ?? '');
$nurId = (string)($_GET['id'] ?? '');
$katFilter = (string)($_GET['katalog'] ?? '');
if (!in_array($katFilter, ['', 'ja', 'nein'], true)) {
    $katFilter = '';
}
if ($nurId !== '') {
    $q = lq_frage_finden($nurId);
    $fach = $q ? $q['teilbereich'] : $fach;
}
if (!in_array($fach, $faecher, true)) {
    $fach = $faecher[0];
}
if (!in_array($statusFilter, ['', 'entwurf', 'geprueft', 'verworfen', 'gemeldet'], true)) {
    $statusFilter = '';
}
$filterQuery = http_build_query(array_filter(['fach' => $fach, 'einheit' => $einheit, 'status' => $statusFilter, 'katalog' => $katFilter, 'id' => $nurId], 'strlen'));
$katalog = lq_fragen_daten()['kataloge'][$fach] ?? null;

if (lq_ist_post()) {
    lq_csrf_pruefen();
    $auftraege = [];
    if (!empty($_POST['einzeln'])) {
        [$neu, $schluessel] = array_pad(explode('|', (string)$_POST['einzeln'], 2), 2, '');
        $auftraege = [$schluessel];
    } else {
        $neu = (string)($_POST['neu'] ?? '');
        $auftraege = is_array($_POST['ausw'] ?? null) ? array_map('strval', $_POST['ausw']) : [];
    }
    $n = 0;
    if (in_array($neu, ['entwurf', 'geprueft', 'verworfen'], true)) {
        // Nur Fragen, die es in dieser Version wirklich gibt
        $gibt = [];
        foreach ($alle as $q) {
            $gibt[$q['id'] . '|' . $q['version']] = true;
        }
        foreach ($auftraege as $s) {
            if (!isset($gibt[$s])) {
                continue;
            }
            [$fid, $ver] = explode('|', $s, 2);
            lq_abfrage(
                'INSERT INTO freigaben (frage_id, version, status, geaendert) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), geaendert = VALUES(geaendert)',
                [$fid, (int)$ver, $neu, lq_jetzt()]
            );
            $n++;
        }
    }
    $wort = ['entwurf' => 'auf Entwurf gesetzt', 'geprueft' => 'freigegeben', 'verworfen' => 'verworfen'][$neu] ?? '';
    lq_meldung($n ? ($n === 1 ? '1 Frage ' : $n . ' Fragen ') . $wort . '.' : 'Keine Frage ausgewählt.', $n ? 'ok' : 'fehler');
    $anker = count($auftraege) === 1 && $n === 1 ? '#q-' . explode('|', $auftraege[0])[0] : '';
    lq_weiter(lq_url('admin/fragen.php') . '?' . $filterQuery . $anker);
}

$freigaben = lq_freigaben();
$meldZahl = [];
foreach (lq_abfrage('SELECT frage_id, COUNT(*) AS n FROM meldungen WHERE erledigt IS NULL GROUP BY frage_id')->fetchAll() as $r) {
    $meldZahl[$r['frage_id']] = (int)$r['n'];
}

// Zähler je Fach für die Auswahlliste
$zahlen = [];
foreach ($alle as $q) {
    $s = lq_status($q, $freigaben);
    $zahlen[$q['teilbereich']][$s] = ($zahlen[$q['teilbereich']][$s] ?? 0) + 1;
}

$imFach = array_values(array_filter($alle, fn($q) => $q['teilbereich'] === $fach));
$einheiten = array_values(array_unique(array_map(fn($q) => $q['einheit'], $imFach)));
natcasesort($einheiten);
$liste = array_values(array_filter($imFach, function ($q) use ($einheit, $statusFilter, $katFilter, $nurId, $freigaben, $meldZahl) {
    if ($nurId !== '') {
        return $q['id'] === $nurId;
    }
    if ($einheit !== '' && $q['einheit'] !== $einheit) {
        return false;
    }
    if ($katFilter !== '' && ($katFilter === 'ja') !== !empty($q['katalog'])) {
        return false;
    }
    if ($statusFilter === 'gemeldet') {
        return isset($meldZahl[$q['id']]);
    }
    return $statusFilter === '' || lq_status($q, $freigaben) === $statusFilter;
}));

$statusText = ['entwurf' => ['Entwurf', 'warn'], 'geprueft' => ['freigegeben', 'ok'], 'verworfen' => ['verworfen', 'bad']];
$schwierig = [1 => 'leicht', 2 => 'mittel', 3 => 'schwer'];

lq_kopf('Fragen', $admin, 'admin/fragen.php', ['breit' => true]);
?>
<h1>Fragen prüfen</h1>
<form method="get" class="filter card">
  <label>Fach
    <select name="fach" data-absenden>
      <?php foreach ($faecher as $f): $z = $zahlen[$f] ?? []; ?>
        <option value="<?= h($f) ?>"<?= $f === $fach ? ' selected' : '' ?>><?= h($f) ?> (<?= ($z['entwurf'] ?? 0) ?> offen)</option>
      <?php endforeach; ?>
    </select></label>
  <label>Einheit
    <select name="einheit">
      <option value="">alle</option>
      <?php foreach ($einheiten as $e): ?><option value="<?= h($e) ?>"<?= $e === $einheit ? ' selected' : '' ?>><?= h($e) ?></option><?php endforeach; ?>
    </select></label>
  <label>Status
    <select name="status">
      <?php foreach (['' => 'alle', 'entwurf' => 'Entwurf', 'geprueft' => 'freigegeben', 'verworfen' => 'verworfen', 'gemeldet' => 'mit offener Meldung'] as $wert => $text): ?>
        <option value="<?= h($wert) ?>"<?= $wert === $statusFilter ? ' selected' : '' ?>><?= h($text) ?></option>
      <?php endforeach; ?>
    </select></label>
  <?php if ($katalog): ?>
  <label>Lernkatalog
    <select name="katalog">
      <?php foreach (['' => 'alle', 'ja' => 'nur Fragen aus dem Lernkatalog', 'nein' => 'ohne Lernkatalog-Nummer'] as $wert => $text): ?>
        <option value="<?= h($wert) ?>"<?= $wert === $katFilter ? ' selected' : '' ?>><?= h($text) ?></option>
      <?php endforeach; ?>
    </select></label>
  <?php endif; ?>
  <button class="btn" type="submit">Anzeigen</button>
</form>

<?php if ($nurId !== ''): ?><p><a href="fragen.php?fach=<?= urlencode($fach) ?>">← Alle Fragen in <?= h($fach) ?></a></p><?php endif; ?>
<p class="kleintext"><?= count($liste) ?> Fragen. Freigegebene Fragen sehen alle Nutzer des Fachs. Eine neue Version einer Frage ist wieder Entwurf.</p>

<?php if ($liste): ?>
<form method="post" action="?<?= h($filterQuery) ?>" id="fragenform">
  <?= lq_csrf_feld() ?>
  <?php foreach ($liste as $q):
      $st = lq_status($q, $freigaben);
      $schluessel = $q['id'] . '|' . $q['version'];
  ?>
    <article class="card afrage" id="q-<?= h($q['id']) ?>">
      <div class="kopfzeile">
        <label><input type="checkbox" name="ausw[]" value="<?= h($schluessel) ?>"><code><?= h($q['id']) ?></code></label>
        <span class="kleintext">Version <?= (int)$q['version'] ?></span>
        <span class="badge <?= $statusText[$st][1] ?>"><?= $statusText[$st][0] ?></span>
        <span class="badge"><?= h($q['einheit']) ?></span>
        <span class="badge"><?= $q['typ'] === 'multi' ? 'mehrere richtig' : 'eine richtig' ?> · <?= $schwierig[$q['schwierigkeit']] ?? '' ?></span>
        <?php if (!empty($q['katalog'])): ?><span class="badge kat">Lernkatalog Nr. <?= h(implode(', ', $q['katalog'])) ?></span><?php endif; ?>
        <?php if ($q['beleg'] === 'fachwissen'): ?><span class="badge warn">Fachwissen, nicht aus den Folien</span><?php endif; ?>
        <?php if (isset($meldZahl[$q['id']])): ?><a class="badge bad" href="meldungen.php?frage=<?= urlencode($q['id']) ?>"><?= $meldZahl[$q['id']] ?> Meldung<?= $meldZahl[$q['id']] > 1 ? 'en' : '' ?></a><?php endif; ?>
      </div>
      <p class="frage"><?= h($q['frage']) ?></p>
      <?php if (!empty($q['zeigen']) && $q['zeigen'] < count($q['optionen'])): ?><p class="kleintext" style="margin:0">Im Quiz erscheinen <?= (int)$q['zeigen'] ?> von <?= count($q['optionen']) ?> Optionen: alle richtigen und jedes Mal andere falsche.</p><?php endif; ?>
      <ul class="aopts">
        <?php foreach ($q['optionen'] as $o): ?>
          <li class="<?= $o['korrekt'] ? 'ja' : 'nein' ?>"><span class="z" aria-label="<?= $o['korrekt'] ? 'richtig' : 'falsch' ?>"><?= $o['korrekt'] ? '✓' : '✗' ?></span><span><?= h($o['text']) ?></span><small><?= h($o['erklaerung']) ?></small></li>
        <?php endforeach; ?>
      </ul>
      <p class="quelle">Quelle: <?= h($q['quelle']) ?><?= !empty($q['materialTitel']) ? ' · ' . h($q['materialTitel']) : '' ?></p>
      <?php if (!empty($q['anmerkung'])): ?><p class="kleintext">Anmerkung: <?= h($q['anmerkung']) ?></p><?php endif; ?>
      <div class="zeile" style="margin-top:10px">
        <?php if ($st !== 'geprueft'): ?><button class="btn klein ok" name="einzeln" value="geprueft|<?= h($schluessel) ?>">Freigeben</button><?php endif; ?>
        <?php if ($st !== 'verworfen'): ?><button class="btn klein gefahr" name="einzeln" value="verworfen|<?= h($schluessel) ?>">Verwerfen</button><?php endif; ?>
        <?php if ($st !== 'entwurf'): ?><button class="btn klein zweit" name="einzeln" value="entwurf|<?= h($schluessel) ?>">Zurück auf Entwurf</button><?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
  <div class="leiste-aktionen">
    <label class="wahl" style="padding:0"><input type="checkbox" id="alleWaehlen"><span>alle wählen</span></label>
    <button class="btn klein ok" name="neu" value="geprueft">Markierte freigeben</button>
    <button class="btn klein gefahr" name="neu" value="verworfen">Markierte verwerfen</button>
    <button class="btn klein zweit" name="neu" value="entwurf">Markierte auf Entwurf</button>
  </div>
</form>
<?php else: ?>
  <section class="card"><p>Keine Fragen für diese Auswahl.</p></section>
<?php endif; ?>
<?php lq_fuss(['assets/admin.js?v=1']);

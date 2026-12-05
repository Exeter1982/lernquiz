<?php
// Fragen prüfen und freigeben. Eine Freigabe gilt für genau eine Version einer Frage.
// Der Admin sieht alle Fächer. Prüfer (Co-Admins) sehen nur ihre Fächer: Sie können Fragen
// freigeben, eine Freigabe zurücknehmen und Fehler melden, aber nichts verwerfen.
require __DIR__ . '/../inc/app.php';

$u = lq_pruefer_noetig();
$istAdmin = $u['admin'];
$uid = (int)$u['id'];
$faecher = $u['pruefen'];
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
$statusWahl = $istAdmin
    ? ['' => 'alle', 'entwurf' => 'Entwurf', 'geprueft' => 'freigegeben', 'verworfen' => 'verworfen', 'gemeldet' => 'mit offener Meldung']
    : ['' => 'alle', 'entwurf' => 'noch offen', 'geprueft' => 'freigegeben', 'gemeldet' => 'mit offener Meldung'];
if (!isset($statusWahl[$statusFilter])) {
    $statusFilter = '';
}
$filterQuery = http_build_query(array_filter(['fach' => $fach, 'einheit' => $einheit, 'status' => $statusFilter, 'katalog' => $katFilter, 'id' => $nurId], 'strlen'));
$katalog = lq_fragen_daten()['kataloge'][$fach] ?? null;

// Fragen, die dieser Nutzer bearbeiten darf: "id|version" => Frage
function lq_bearbeitbar(array $alle, array $faecher): array
{
    $m = [];
    $erlaubt = array_flip($faecher);
    foreach ($alle as $q) {
        if (isset($erlaubt[$q['teilbereich']])) {
            $m[$q['id'] . '|' . $q['version']] = $q;
        }
    }
    return $m;
}

if (lq_ist_post()) {
    lq_csrf_pruefen();
    $gibt = lq_bearbeitbar($alle, $faecher);
    $freigaben = lq_freigaben();
    $zurueck = lq_url('admin/fragen.php') . '?' . $filterQuery;

    // Fehler melden (Prüfer und Admin)
    if (isset($_POST['melden'])) {
        $s = (string)$_POST['melden'];
        $texte = is_array($_POST['melden_text'] ?? null) ? $_POST['melden_text'] : [];
        $text = trim((string)($texte[$s] ?? ''));
        $q = $gibt[$s] ?? null;
        if (!$q || (!$istAdmin && lq_status($q, $freigaben) === 'verworfen')) {
            lq_meldung('Diese Frage gibt es hier nicht.', 'fehler');
        } elseif ($text === '' || mb_strlen($text) > 2000) {
            lq_meldung('Bitte beschreibe den Fehler (höchstens 2000 Zeichen).', 'fehler');
        } elseif ((int)lq_abfrage('SELECT COUNT(*) FROM meldungen WHERE nutzer_id = ? AND erstellt > ?', [$uid, lq_jetzt(-3600)])->fetchColumn() >= 30) {
            lq_meldung('Zu viele Meldungen in kurzer Zeit. Bitte später weitermachen.', 'fehler');
        } else {
            lq_abfrage(
                'INSERT INTO meldungen (nutzer_id, frage_id, version, text, erstellt) VALUES (?, ?, ?, ?, ?)',
                [$uid, $q['id'], (int)$q['version'], $text, lq_jetzt()]
            );
            lq_meldung('Danke! Der Fehler ist gemeldet.');
        }
        lq_weiter($zurueck . ($q ? '#q-' . $q['id'] : ''));
    }

    $auftraege = [];
    if (!empty($_POST['einzeln'])) {
        [$neu, $schluessel] = array_pad(explode('|', (string)$_POST['einzeln'], 2), 2, '');
        $auftraege = [$schluessel];
    } elseif ($istAdmin) {
        $neu = (string)($_POST['neu'] ?? '');
        $auftraege = is_array($_POST['ausw'] ?? null) ? array_map('strval', $_POST['ausw']) : [];
    } else {
        $neu = '';
    }
    $n = 0;
    $erlaubt = $istAdmin ? ['entwurf', 'geprueft', 'verworfen'] : ['entwurf', 'geprueft'];
    if (in_array($neu, $erlaubt, true)) {
        foreach ($auftraege as $s) {
            $q = $gibt[$s] ?? null;
            if (!$q) {
                continue;
            }
            $alt = lq_status($q, $freigaben);
            // Prüfer: nur Entwurf → freigegeben und freigegeben → Entwurf. Verworfenes bleibt Sache des Admins.
            if (!$istAdmin && ($alt === 'verworfen' || ($neu === 'entwurf' && $alt !== 'geprueft'))) {
                continue;
            }
            if ($alt === $neu) {
                continue;
            }
            lq_status_setzen($q['id'], (int)$q['version'], $neu, $uid);
            $n++;
        }
    }
    $wort = ['entwurf' => $istAdmin ? 'auf Entwurf gesetzt' : 'wieder auf offen gesetzt', 'geprueft' => 'freigegeben', 'verworfen' => 'verworfen'][$neu] ?? '';
    lq_meldung($n ? ($n === 1 ? '1 Frage ' : $n . ' Fragen ') . $wort . '.' : 'Nichts geändert.', $n ? 'ok' : 'fehler');
    $anker = count($auftraege) === 1 && $n === 1 ? '#q-' . explode('|', $auftraege[0])[0] : '';
    lq_weiter($zurueck . $anker);
}

$freigaben = lq_freigaben();
$letzte = lq_letzte_pruefungen();
$offen = [];
foreach (lq_abfrage('SELECT frage_id, version, text, erstellt FROM meldungen WHERE erledigt IS NULL ORDER BY erstellt')->fetchAll() as $r) {
    $offen[$r['frage_id']][] = $r;
}

// Zähler je Fach für die Auswahlliste und den Fortschritt
$zahlen = [];
foreach ($alle as $q) {
    $s = lq_status($q, $freigaben);
    $zahlen[$q['teilbereich']][$s] = ($zahlen[$q['teilbereich']][$s] ?? 0) + 1;
}
$zf = $zahlen[$fach] ?? [];
$imFachGesamt = ($zf['entwurf'] ?? 0) + ($zf['geprueft'] ?? 0);
$imFachFrei = $zf['geprueft'] ?? 0;
$vonMir = 0;
foreach ($letzte as $schl => $p) {
    if ((int)$p['nutzer_id'] === $uid && $p['status'] === 'geprueft' && ($freigaben[$schl] ?? '') === 'geprueft') {
        $vonMir++;
    }
}

$imFach = array_values(array_filter($alle, fn($q) => $q['teilbereich'] === $fach && ($istAdmin || lq_status($q, $freigaben) !== 'verworfen')));
$einheiten = array_values(array_unique(array_map(fn($q) => $q['einheit'], $imFach)));
natcasesort($einheiten);
$liste = array_values(array_filter($imFach, function ($q) use ($einheit, $statusFilter, $katFilter, $nurId, $freigaben, $offen) {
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
        return isset($offen[$q['id']]);
    }
    return $statusFilter === '' || lq_status($q, $freigaben) === $statusFilter;
}));

$statusText = ['entwurf' => [$istAdmin ? 'Entwurf' : 'noch offen', 'warn'], 'geprueft' => ['freigegeben', 'ok'], 'verworfen' => ['verworfen', 'bad']];
$schwierig = [1 => 'leicht', 2 => 'mittel', 3 => 'schwer'];

// Wer hat den aktuellen Status gesetzt? Prüfer sehen keine Namen anderer.
function lq_von(?array $p, array $u): string
{
    if (!$p) {
        return '';
    }
    if ((int)$p['nutzer_id'] === (int)$u['id']) {
        $wer = 'von dir';
    } elseif ($u['admin']) {
        $wer = $p['email'] !== null ? 'von ' . $p['email'] : 'von einem entfernten Nutzer';
    } else {
        $wer = ($p['rolle'] ?? '') === 'admin' ? 'vom Admin' : 'von einem anderen Prüfer';
    }
    return $wer . ' am ' . lq_datum($p['erstellt']);
}

lq_kopf($istAdmin ? 'Fragen' : 'Prüfen', $u, 'admin/fragen.php', ['breit' => true]);
?>
<h1>Fragen prüfen</h1>
<?php if (!$istAdmin): ?>
<details class="card" open>
  <summary><b>So prüfst du</b></summary>
  <ol class="kleintext regeln">
    <li>Lies die Frage und die Antworten. Grün mit ✓ ist richtig, ✗ ist falsch.</li>
    <li>Vergleiche mit der Folie, die unter „Quelle“ steht. Stimmen Frage, richtige Antwort und Erklärungen?</li>
    <li>Alles in Ordnung: <b>Freigeben</b>. Dann sehen alle die Frage als geprüft.</li>
    <li>Etwas falsch oder unklar: <b>Fehler melden</b> und kurz schreiben, was nicht stimmt (gern mit Folie). Die Frage bleibt dann offen.</li>
  </ol>
  <p class="kleintext">Im Quiz siehst du jedes Mal nur einen Teil der falschen Antworten. Hier stehen alle.</p>
</details>
<?php endif; ?>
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
      <?php foreach ($statusWahl as $wert => $text): ?>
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

<section class="card stand-pruefung">
  <p style="margin:0"><b><?= h($fach) ?>:</b> <?= $imFachFrei ?> von <?= $imFachGesamt ?> Fragen freigegeben<?= $vonMir ? ' · ' . $vonMir . ' davon von dir' : '' ?>.
    <?php if (($zf['entwurf'] ?? 0) && $statusFilter !== 'entwurf'): ?><a href="?<?= h(http_build_query(['fach' => $fach, 'status' => 'entwurf'])) ?>">Nur offene zeigen</a><?php endif; ?></p>
  <div class="fortschritt" role="progressbar" aria-label="Freigegeben in <?= h($fach) ?>" aria-valuemin="0" aria-valuemax="<?= $imFachGesamt ?>" aria-valuenow="<?= $imFachFrei ?>"><i style="width:<?= $imFachGesamt ? round(100 * $imFachFrei / $imFachGesamt, 1) : 0 ?>%"></i></div>
</section>

<?php if ($nurId !== ''): ?><p><a href="fragen.php?fach=<?= urlencode($fach) ?>">← Alle Fragen in <?= h($fach) ?></a></p><?php endif; ?>
<p class="kleintext"><?= count($liste) ?> <?= count($liste) === 1 ? 'Frage' : 'Fragen' ?>. Freigegebene Fragen sehen alle Nutzer des Fachs. Eine neue Version einer Frage ist wieder <?= $istAdmin ? 'Entwurf' : 'offen' ?>.</p>

<?php if ($liste): ?>
<form method="post" action="?<?= h($filterQuery) ?>" id="fragenform">
  <?= lq_csrf_feld() ?>
  <?php foreach ($liste as $q):
      $st = lq_status($q, $freigaben);
      $schluessel = $q['id'] . '|' . $q['version'];
      $p = $letzte[$schluessel] ?? null;
      $von = $p && $p['status'] === $st ? lq_von($p, $u) : '';
      $mel = $offen[$q['id']] ?? [];
  ?>
    <article class="card afrage" id="q-<?= h($q['id']) ?>">
      <div class="kopfzeile">
        <?php if ($istAdmin): ?>
          <label><input type="checkbox" name="ausw[]" value="<?= h($schluessel) ?>"><code><?= h($q['id']) ?></code></label>
        <?php else: ?>
          <code><?= h($q['id']) ?></code>
        <?php endif; ?>
        <span class="kleintext">Version <?= (int)$q['version'] ?></span>
        <span class="badge <?= $statusText[$st][1] ?>"><?= $statusText[$st][0] ?></span>
        <span class="badge"><?= h($q['einheit']) ?></span>
        <span class="badge"><?= $q['typ'] === 'multi' ? 'mehrere richtig' : 'eine richtig' ?> · <?= $schwierig[$q['schwierigkeit']] ?? '' ?></span>
        <?php if (!empty($q['katalog'])): ?><span class="badge kat">Lernkatalog Nr. <?= h(implode(', ', $q['katalog'])) ?></span><?php endif; ?>
        <?php if ($q['beleg'] === 'fachwissen'): ?><span class="badge warn">Fachwissen, nicht aus den Folien</span><?php endif; ?>
        <?php if ($q['beleg'] === 'aufzeichnung'): ?><span class="badge auf">📝 Aus Vorlesungsaufzeichnungen, keine offiziellen Unterlagen</span><?php endif; ?>
        <?php if ($mel): ?>
          <?php if ($istAdmin): ?><a class="badge bad" href="meldungen.php?frage=<?= urlencode($q['id']) ?>"><?= count($mel) ?> Meldung<?= count($mel) > 1 ? 'en' : '' ?></a>
          <?php else: ?><span class="badge bad"><?= count($mel) ?> Meldung<?= count($mel) > 1 ? 'en' : '' ?></span><?php endif; ?>
        <?php endif; ?>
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
      <?php if ($mel): ?>
        <div class="hinweis offene-meldungen">
          <b>Offene Meldung<?= count($mel) > 1 ? 'en' : '' ?>:</b>
          <?php foreach ($mel as $m): ?>
            <p class="meldtext"><?= h($m['text']) ?><span class="kleintext"> · <?= h(lq_datum($m['erstellt'], false)) ?><?= (int)$m['version'] !== (int)$q['version'] ? ' · zu Version ' . (int)$m['version'] : '' ?></span></p>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if ($von): ?><p class="kleintext"><?= $st === 'geprueft' ? 'Freigegeben' : ($st === 'verworfen' ? 'Verworfen' : 'Auf Entwurf gesetzt') ?> <?= h($von) ?>.</p><?php endif; ?>
      <div class="zeile" style="margin-top:10px">
        <?php if ($istAdmin): ?>
          <?php if ($st !== 'geprueft'): ?><button class="btn klein ok" name="einzeln" value="geprueft|<?= h($schluessel) ?>">Freigeben</button><?php endif; ?>
          <?php if ($st !== 'verworfen'): ?><button class="btn klein gefahr" name="einzeln" value="verworfen|<?= h($schluessel) ?>">Verwerfen</button><?php endif; ?>
          <?php if ($st !== 'entwurf'): ?><button class="btn klein zweit" name="einzeln" value="entwurf|<?= h($schluessel) ?>">Zurück auf Entwurf</button><?php endif; ?>
        <?php else: ?>
          <?php if ($st === 'entwurf'): ?><button class="btn klein ok" name="einzeln" value="geprueft|<?= h($schluessel) ?>">Freigeben</button><?php endif; ?>
          <?php if ($st === 'geprueft'): ?><button class="btn klein zweit" name="einzeln" value="entwurf|<?= h($schluessel) ?>">Freigabe zurücknehmen</button><?php endif; ?>
        <?php endif; ?>
      </div>
      <details class="melden">
        <summary>Fehler melden</summary>
        <textarea name="melden_text[<?= h($schluessel) ?>]" rows="3" maxlength="2000" aria-label="Was stimmt bei <?= h($q['id']) ?> nicht?" placeholder="Was stimmt nicht? Zum Beispiel: Laut Folie 12 ist B auch richtig."></textarea>
        <button class="btn klein zweit" name="melden" value="<?= h($schluessel) ?>">Meldung senden</button>
      </details>
    </article>
  <?php endforeach; ?>
  <?php if ($istAdmin): ?>
  <div class="leiste-aktionen">
    <label class="wahl" style="padding:0"><input type="checkbox" id="alleWaehlen"><span>alle wählen</span></label>
    <button class="btn klein ok" name="neu" value="geprueft">Markierte freigeben</button>
    <button class="btn klein gefahr" name="neu" value="verworfen">Markierte verwerfen</button>
    <button class="btn klein zweit" name="neu" value="entwurf">Markierte auf Entwurf</button>
  </div>
  <?php endif; ?>
</form>
<?php else: ?>
  <section class="card"><p>Keine Fragen für diese Auswahl.</p></section>
<?php endif; ?>
<?php lq_fuss(['assets/admin.js?v=1']);

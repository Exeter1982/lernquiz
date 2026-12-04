<?php
// Fragenvorschläge der Nutzer: annehmen, ablehnen, bearbeiten.
// Angenommene Vorschläge macht Claude mit /vorschlaege zu vollständigen MC-Fragen.
require __DIR__ . '/../inc/app.php';

$admin = lq_admin_noetig();
$faecher = lq_faecher();
$ansicht = (string)($_GET['ansicht'] ?? 'offen');
if (!in_array($ansicht, ['offen', 'angenommen', 'abgelehnt', 'alle'], true)) {
    $ansicht = 'offen';
}
$fach = in_array($_GET['fach'] ?? '', $faecher, true) ? (string)$_GET['fach'] : '';
$query = http_build_query(array_filter(['ansicht' => $ansicht, 'fach' => $fach], 'strlen'));

if (lq_ist_post()) {
    lq_csrf_pruefen();
    $id = (int)($_POST['id'] ?? 0);
    $anker = '#v' . $id;
    switch ((string)($_POST['aktion'] ?? '')) {
        case 'annehmen':
            lq_abfrage("UPDATE vorschlaege SET status = 'angenommen', begruendung = '', geaendert = ? WHERE id = ?", [lq_jetzt(), $id]);
            lq_meldung('Vorschlag ' . $id . ' angenommen. Er steht jetzt unter „Für Claude“ bereit.');
            break;
        case 'ablehnen':
            $grund = mb_substr(trim((string)($_POST['begruendung'] ?? '')), 0, 500);
            lq_abfrage("UPDATE vorschlaege SET status = 'abgelehnt', begruendung = ?, geaendert = ? WHERE id = ?", [$grund, lq_jetzt(), $id]);
            lq_meldung('Vorschlag ' . $id . ' abgelehnt.');
            break;
        case 'offen':
            lq_abfrage("UPDATE vorschlaege SET status = 'offen', geaendert = ? WHERE id = ?", [lq_jetzt(), $id]);
            lq_meldung('Vorschlag ' . $id . ' ist wieder offen.');
            break;
        case 'speichern':
            [$fehler, $d] = lq_vorschlag_pruefen($_POST, $faecher);
            if ($fehler !== '') {
                lq_meldung($fehler, 'fehler');
            } else {
                lq_abfrage(
                    'UPDATE vorschlaege SET fach = ?, einheit = ?, frage = ?, antwort = ?, quelle = ?, anmerkung = ?, geaendert = ? WHERE id = ?',
                    [$d['fach'], $d['einheit'], $d['frage'], $d['antwort'], $d['quelle'], $d['anmerkung'], lq_jetzt(), $id]
                );
                lq_meldung('Vorschlag ' . $id . ' gespeichert.');
            }
            break;
        case 'loeschen':
            lq_abfrage('DELETE FROM vorschlaege WHERE id = ?', [$id]);
            lq_meldung('Vorschlag ' . $id . ' gelöscht.');
            $anker = '';
            break;
    }
    lq_weiter(lq_url('admin/vorschlaege.php') . '?' . $query . $anker);
}

$imQuiz = lq_vorschlag_fragen();

// Angenommen, aber noch nicht als Frage im Repository: Text zum Einfügen bei Claude
$offenFuerClaude = array_values(array_filter(
    lq_abfrage("SELECT * FROM vorschlaege WHERE status = 'angenommen' ORDER BY fach, id")->fetchAll(),
    fn($v) => !isset($imQuiz[(int)$v['id']])
));
$claudeText = '';
foreach ($offenFuerClaude as $v) {
    $claudeText .= "Vorschlag " . $v['id'] . "\n"
        . 'Fach: ' . $v['fach'] . "\n"
        . 'Einheit: ' . ($v['einheit'] !== '' ? $v['einheit'] : 'keine Angabe') . "\n"
        . 'Quelle: ' . ($v['quelle'] !== '' ? $v['quelle'] : 'keine Angabe') . "\n"
        . 'Frage: ' . $v['frage'] . "\n"
        . 'Antwort: ' . $v['antwort'] . "\n"
        . (trim((string)$v['anmerkung']) !== '' ? 'Anmerkung: ' . $v['anmerkung'] . "\n" : '')
        . "---\n";
}

$wo = [];
$werte = [];
if ($ansicht !== 'alle') {
    $wo[] = 'v.status = ?';
    $werte[] = $ansicht;
}
if ($fach !== '') {
    $wo[] = 'v.fach = ?';
    $werte[] = $fach;
}
$liste = lq_abfrage(
    'SELECT v.*, n.email FROM vorschlaege v LEFT JOIN nutzer n ON n.id = v.nutzer_id'
    . ($wo ? ' WHERE ' . implode(' AND ', $wo) : '') . ' ORDER BY v.erstellt ' . ($ansicht === 'offen' ? 'ASC' : 'DESC') . ' LIMIT 500',
    $werte
)->fetchAll();
$zahlen = [];
foreach (lq_abfrage('SELECT status, COUNT(*) AS n FROM vorschlaege GROUP BY status')->fetchAll() as $r) {
    $zahlen[$r['status']] = (int)$r['n'];
}
$statusText = ['offen' => ['offen', 'warn'], 'angenommen' => ['angenommen', 'ok'], 'abgelehnt' => ['abgelehnt', 'bad']];

lq_kopf('Vorschläge', $admin, 'admin/vorschlaege.php', ['breit' => true]);
?>
<h1>Fragenvorschläge</h1>

<?php if ($offenFuerClaude): ?>
  <section class="card linkbox">
    <h2><?= count($offenFuerClaude) ?> angenommene<?= count($offenFuerClaude) === 1 ? 'r Vorschlag wartet' : ' Vorschläge warten' ?> auf Claude</h2>
    <ol class="kleintext" style="margin:0 0 8px;padding-left:20px">
      <li>Text kopieren.</li>
      <li>In Claude Code (Sitzung mit dem Repository) <code>/vorschlaege</code> eingeben und den Text einfügen.</li>
      <li>Claude gleicht die Antworten mit den Folien ab, ergänzt falsche Antwortmöglichkeiten und Erklärungen und lädt die Fragen hoch.</li>
      <li>Die neuen Fragen erscheinen unter <a href="fragen.php?status=entwurf">Fragen</a> als Entwurf. Dort gibst du sie frei.</li>
    </ol>
    <textarea readonly id="claudeText" rows="6" aria-label="Text für Claude"><?= h($claudeText) ?></textarea>
    <div class="zeile" style="margin-top:8px"><button class="btn klein" type="button" data-kopieren="claudeText">Text kopieren</button></div>
  </section>
<?php endif; ?>

<form method="get" class="filter">
  <label>Anzeigen
    <select name="ansicht">
      <?php foreach (['offen' => 'Offen', 'angenommen' => 'Angenommen', 'abgelehnt' => 'Abgelehnt', 'alle' => 'Alle'] as $wert => $text): ?>
        <option value="<?= $wert ?>"<?= $wert === $ansicht ? ' selected' : '' ?>><?= $text ?><?= $wert !== 'alle' ? ' (' . ($zahlen[$wert] ?? 0) . ')' : '' ?></option>
      <?php endforeach; ?>
    </select></label>
  <label>Fach
    <select name="fach">
      <option value="">alle</option>
      <?php foreach ($faecher as $f): ?><option value="<?= h($f) ?>"<?= $f === $fach ? ' selected' : '' ?>><?= h($f) ?></option><?php endforeach; ?>
    </select></label>
  <button class="btn" type="submit">Anzeigen</button>
</form>

<?php if (!$liste): ?>
  <section class="card"><p>Keine Vorschläge für diese Auswahl.</p></section>
<?php endif; ?>
<?php foreach ($liste as $v):
    $id = (int)$v['id'];
    $alsFrage = $imQuiz[$id] ?? [];
?>
  <section class="card afrage" id="v<?= $id ?>">
    <div class="nutzer-kopf">
      <span class="kopfzeile" style="margin:0">
        <b>Nr. <?= $id ?></b>
        <span class="badge <?= $statusText[$v['status']][1] ?>"><?= $statusText[$v['status']][0] ?></span>
        <?php foreach ($alsFrage as $fid): ?><a class="badge ok" href="fragen.php?id=<?= urlencode($fid) ?>">im Quiz: <?= h($fid) ?></a><?php endforeach; ?>
      </span>
      <span class="kleintext"><?= h(lq_datum($v['erstellt'])) ?> · <?= $v['email'] !== null ? h($v['email']) : 'entfernter Nutzer' ?></span>
    </div>
    <p class="kleintext" style="margin:6px 0 0"><?= h($v['fach']) ?><?= $v['einheit'] !== '' ? ' · ' . h($v['einheit']) : '' ?><?= $v['quelle'] !== '' ? ' · Quelle: ' . h($v['quelle']) : '' ?></p>
    <p class="frage meldtext"><?= h($v['frage']) ?></p>
    <p class="meldtext"><b>Antwort:</b> <?= h($v['antwort']) ?></p>
    <?php if (trim((string)$v['anmerkung']) !== ''): ?><p class="meldtext kleintext"><b>Anmerkung:</b> <?= h($v['anmerkung']) ?></p><?php endif; ?>
    <?php if ($v['status'] === 'abgelehnt' && $v['begruendung'] !== ''): ?><p class="kleintext">Begründung: <?= h($v['begruendung']) ?></p><?php endif; ?>

    <details>
      <summary class="kleintext">Bearbeiten</summary>
      <form method="post" action="?<?= h($query) ?>" class="formular">
        <?= lq_csrf_feld() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aktion" value="speichern">
        <div class="felder">
          <label>Fach<select name="fach"><?php foreach ($faecher as $f): ?><option<?= $f === $v['fach'] ? ' selected' : '' ?>><?= h($f) ?></option><?php endforeach; ?></select></label>
          <label>Einheit<input type="text" name="einheit" value="<?= h($v['einheit']) ?>" maxlength="150"></label>
          <label>Quelle<input type="text" name="quelle" value="<?= h($v['quelle']) ?>" maxlength="200"></label>
        </div>
        <label>Frage<textarea name="frage" maxlength="1500" required><?= h($v['frage']) ?></textarea></label>
        <label>Antwort<textarea name="antwort" maxlength="1500" required><?= h($v['antwort']) ?></textarea></label>
        <label>Anmerkung<textarea name="anmerkung" maxlength="1500" style="min-height:60px"><?= h((string)$v['anmerkung']) ?></textarea></label>
        <button class="btn klein" type="submit">Speichern</button>
      </form>
    </details>

    <div class="zeile" style="margin-top:10px">
      <?php if ($v['status'] === 'offen'): ?>
        <form method="post" action="?<?= h($query) ?>" class="inline"><?= lq_csrf_feld() ?><input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn klein ok" name="aktion" value="annehmen">Annehmen</button></form>
        <form method="post" action="?<?= h($query) ?>" class="zeile" style="gap:6px"><?= lq_csrf_feld() ?><input type="hidden" name="id" value="<?= $id ?>">
          <input type="text" name="begruendung" maxlength="500" placeholder="Begründung (optional, sieht die Person)" style="width:auto;min-width:260px;padding:5px 10px">
          <button class="btn klein gefahr" name="aktion" value="ablehnen">Ablehnen</button></form>
      <?php elseif (!$alsFrage): ?>
        <form method="post" action="?<?= h($query) ?>" class="inline"><?= lq_csrf_feld() ?><input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn klein zweit" name="aktion" value="offen">Wieder öffnen</button></form>
      <?php endif; ?>
      <form method="post" action="?<?= h($query) ?>" class="inline" data-bestaetigen="Vorschlag <?= $id ?> endgültig löschen?"><?= lq_csrf_feld() ?><input type="hidden" name="id" value="<?= $id ?>">
        <button class="btn klein gefahr" name="aktion" value="loeschen">Löschen</button></form>
    </div>
  </section>
<?php endforeach; ?>
<?php lq_fuss(['assets/admin.js?v=1']);

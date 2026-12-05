<?php
// Meldungen der Nutzer zu einzelnen Fragen
require __DIR__ . '/../inc/app.php';

$admin = lq_admin_noetig();
$ansicht = (string)($_GET['ansicht'] ?? 'offen');
if (!in_array($ansicht, ['offen', 'erledigt', 'alle'], true)) {
    $ansicht = 'offen';
}
$frage = (string)($_GET['frage'] ?? '');
$query = http_build_query(array_filter(['ansicht' => $ansicht, 'frage' => $frage], 'strlen'));

if (lq_ist_post()) {
    lq_csrf_pruefen();
    $id = (int)($_POST['id'] ?? 0);
    switch ((string)($_POST['aktion'] ?? '')) {
        case 'erledigt':
            lq_abfrage('UPDATE meldungen SET erledigt = ? WHERE id = ?', [lq_jetzt(), $id]);
            lq_meldung('Als erledigt markiert.');
            break;
        case 'offen':
            lq_abfrage('UPDATE meldungen SET erledigt = NULL WHERE id = ?', [$id]);
            lq_meldung('Wieder offen.');
            break;
        case 'loeschen':
            lq_abfrage('DELETE FROM meldungen WHERE id = ?', [$id]);
            lq_meldung('Meldung gelöscht.');
            break;
    }
    lq_weiter(lq_url('admin/meldungen.php') . '?' . $query);
}

$wo = [];
$werte = [];
if ($ansicht === 'offen') {
    $wo[] = 'm.erledigt IS NULL';
} elseif ($ansicht === 'erledigt') {
    $wo[] = 'm.erledigt IS NOT NULL';
}
if ($frage !== '') {
    $wo[] = 'm.frage_id = ?';
    $werte[] = $frage;
}
$liste = lq_abfrage(
    'SELECT m.*, n.email, (SELECT COUNT(*) FROM pruefer_faecher pf WHERE pf.nutzer_id = m.nutzer_id) AS prueft FROM meldungen m LEFT JOIN nutzer n ON n.id = m.nutzer_id'
    . ($wo ? ' WHERE ' . implode(' AND ', $wo) : '') . ' ORDER BY m.erstellt DESC LIMIT 500',
    $werte
)->fetchAll();

lq_kopf('Meldungen', $admin, 'admin/meldungen.php', ['breit' => true]);
?>
<h1>Meldungen</h1>
<p class="zeile">
  <?php foreach (['offen' => 'Offen', 'erledigt' => 'Erledigt', 'alle' => 'Alle'] as $wert => $text): ?>
    <a href="?<?= h(http_build_query(array_filter(['ansicht' => $wert, 'frage' => $frage], 'strlen'))) ?>"<?= $wert === $ansicht ? ' aria-current="page" style="font-weight:700"' : '' ?>><?= $text ?></a>
  <?php endforeach; ?>
  <?php if ($frage !== ''): ?><span class="kleintext">· nur Frage <code><?= h($frage) ?></code> · <a href="?ansicht=<?= h($ansicht) ?>">alle Fragen</a></span><?php endif; ?>
</p>

<?php if (!$liste): ?>
  <section class="card"><p>Keine Meldungen<?= $ansicht === 'offen' ? ' offen' : '' ?>.</p></section>
<?php endif; ?>
<?php foreach ($liste as $m):
    $q = lq_frage_finden($m['frage_id']);
?>
  <section class="card">
    <div class="nutzer-kopf">
      <span><code><?= h($m['frage_id']) ?></code> <span class="kleintext">Version <?= (int)$m['version'] ?><?= $q && (int)$q['version'] !== (int)$m['version'] ? ' (aktuell: Version ' . (int)$q['version'] . ')' : '' ?></span></span>
      <span class="kleintext"><?= h(lq_datum($m['erstellt'])) ?> · <?= $m['email'] !== null ? h($m['email']) : 'entfernter Nutzer' ?><?= (int)$m['prueft'] ? ' <span class="badge kat">Prüfer</span>' : '' ?></span>
    </div>
    <?php if ($q): ?>
      <p class="kleintext" style="margin:6px 0 0"><?= h($q['teilbereich']) ?> · <?= h($q['einheit']) ?></p>
      <p style="margin:2px 0 0;font-weight:600"><?= h($q['frage']) ?></p>
    <?php else: ?>
      <p class="kleintext">Diese Frage gibt es nicht mehr.</p>
    <?php endif; ?>
    <p class="meldtext banner" style="font-weight:400;background:var(--accent-soft)"><?= h($m['text']) ?></p>
    <div class="zeile">
      <?php if ($q): ?><a class="btn klein zweit" href="fragen.php?id=<?= urlencode($m['frage_id']) ?>">Frage ansehen</a><?php endif; ?>
      <form method="post" action="?<?= h($query) ?>" class="inline"><?= lq_csrf_feld() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
        <?php if ($m['erledigt'] === null): ?>
          <button class="btn klein" name="aktion" value="erledigt">Erledigt</button>
        <?php else: ?>
          <span class="kleintext">erledigt am <?= h(lq_datum($m['erledigt'])) ?></span>
          <button class="btn klein zweit" name="aktion" value="offen">Wieder öffnen</button>
        <?php endif; ?>
      </form>
      <form method="post" action="?<?= h($query) ?>" class="inline" data-bestaetigen="Meldung endgültig löschen?"><?= lq_csrf_feld() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
        <button class="btn klein gefahr" name="aktion" value="loeschen">Löschen</button></form>
    </div>
  </section>
<?php endforeach; ?>
<?php lq_fuss(['assets/admin.js?v=1']);

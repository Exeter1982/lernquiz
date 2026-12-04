<?php
// Erinnerungsmails abbestellen: Link aus jeder Erinnerungsmail, ohne Anmeldung.
// GET zeigt nur eine Rückfrage (Virenscanner öffnen Links in Mails oft automatisch).
// POST meldet ab: über den Knopf hier oder direkt aus dem Mailprogramm (List-Unsubscribe-Post, RFC 8058).
require __DIR__ . '/inc/app.php';

lq_schema_aktualisieren();
$n = $_POST['n'] ?? $_GET['n'] ?? '';
$t = $_POST['t'] ?? $_GET['t'] ?? '';
$nid = is_string($n) && ctype_digit($n) ? (int)$n : 0;
$t = is_string($t) ? $t : '';
$gueltig = $nid > 0 && preg_match('/^[0-9a-f]{32}$/', $t) && hash_equals(lq_abmelde_token($nid), $t);
$fertig = false;
if ($gueltig && lq_ist_post()) {
    lq_abfrage('UPDATE erinnerung SET aktiv = 0 WHERE nutzer_id = ?', [$nid]);
    $fertig = true;
}
if (!$gueltig) {
    http_response_code(400);
}
lq_kopf('Erinnerung abbestellen');
?>
<section class="card schmal">
  <h1>Erinnerungsmails</h1>
  <?php if (!$gueltig): ?>
    <p>Dieser Abmeldelink ist ungültig. Bitte den Link aus der Mail vollständig kopieren oder die Erinnerung im Lernquiz unter <a href="<?= h(lq_url('konto.php')) ?>">Konto</a> ausschalten.</p>
  <?php elseif ($fertig): ?>
    <div class="banner ok" role="status">Abgemeldet. Du bekommst keine Erinnerungen mehr.</div>
    <p class="kleintext">Wieder einschalten kannst du sie jederzeit im Lernquiz unter <a href="<?= h(lq_url('konto.php')) ?>">Konto</a>.</p>
  <?php else: ?>
    <p>Möchtest du keine Erinnerungsmails mehr vom Lernquiz bekommen?</p>
    <form method="post">
      <input type="hidden" name="n" value="<?= $nid ?>">
      <input type="hidden" name="t" value="<?= h($t) ?>">
      <button class="btn" type="submit">Ja, abmelden</button>
    </form>
  <?php endif; ?>
</section>
<?php lq_fuss();

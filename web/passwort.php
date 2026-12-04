<?php
// Passwort festlegen über einen Einladungs- oder Reset-Link (passwort.php?t=...)
require __DIR__ . '/inc/app.php';

$token = (string)($_GET['t'] ?? '');
$link = lq_link_finden($token);
if (!$link) {
    lq_fehlerseite('Link ungültig', 'Der Link ist abgelaufen, wurde schon benutzt oder ist unvollständig. Bitte beim Admin nach einem neuen Link fragen.', 404);
}

$fehler = '';
if (lq_ist_post()) {
    lq_csrf_pruefen();
    $pw = (string)($_POST['passwort'] ?? '');
    $fehler = lq_passwort_pruefen($pw, (string)($_POST['wdh'] ?? '')) ?? '';
    if ($fehler === '') {
        lq_abfrage(
            'UPDATE nutzer SET passwort = ?, sitzung_version = sitzung_version + 1 WHERE id = ?',
            [password_hash($pw, PASSWORD_DEFAULT), $link['id']]
        );
        lq_abfrage('DELETE FROM tokens WHERE nutzer_id = ?', [$link['id']]);
        lq_anmelden(lq_abfrage('SELECT * FROM nutzer WHERE id = ?', [$link['id']])->fetch());
        lq_meldung($link['zweck'] === 'einladung' ? 'Passwort gespeichert. Willkommen beim Lernquiz!' : 'Neues Passwort gespeichert.');
        lq_weiter(lq_url());
    }
}

$einladung = $link['zweck'] === 'einladung';
lq_kopf($einladung ? 'Willkommen' : 'Neues Passwort');
?>
<section class="card schmal">
  <h1><?= $einladung ? 'Willkommen beim Lernquiz' : 'Neues Passwort festlegen' ?></h1>
  <p>Konto: <b><?= h($link['email']) ?></b></p>
  <?php if ($fehler): ?><div class="banner bad" role="alert"><?= h($fehler) ?></div><?php endif; ?>
  <form method="post" action="?t=<?= h($token) ?>" class="formular">
    <?= lq_csrf_feld() ?>
    <input type="email" name="email" value="<?= h($link['email']) ?>" autocomplete="username" hidden>
    <label>Passwort <small>(mindestens <?= LQ_MIN_PASSWORT ?> Zeichen)</small>
      <input type="password" name="passwort" required minlength="<?= LQ_MIN_PASSWORT ?>" autocomplete="new-password" autofocus></label>
    <label>Passwort wiederholen
      <input type="password" name="wdh" required minlength="<?= LQ_MIN_PASSWORT ?>" autocomplete="new-password"></label>
    <button class="btn" type="submit">Passwort speichern</button>
  </form>
</section>
<?php lq_fuss();

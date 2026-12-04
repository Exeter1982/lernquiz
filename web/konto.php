<?php
require __DIR__ . '/inc/app.php';

$u = lq_login_noetig();
$fehler = '';

if (lq_ist_post()) {
    lq_csrf_pruefen();
    $alt = (string)($_POST['alt'] ?? '');
    $neu = (string)($_POST['passwort'] ?? '');
    if (!password_verify($alt, (string)$u['passwort'])) {
        $fehler = 'Das bisherige Passwort stimmt nicht.';
    } else {
        $fehler = lq_passwort_pruefen($neu, (string)($_POST['wdh'] ?? '')) ?? '';
    }
    if ($fehler === '') {
        // Neue Sitzungsversion: Alle anderen Geräte werden abgemeldet
        lq_abfrage('UPDATE nutzer SET passwort = ?, sitzung_version = sitzung_version + 1 WHERE id = ?', [password_hash($neu, PASSWORD_DEFAULT), $u['id']]);
        lq_anmelden(lq_abfrage('SELECT * FROM nutzer WHERE id = ?', [$u['id']])->fetch());
        lq_meldung('Passwort geändert. Andere Geräte sind jetzt abgemeldet.');
        lq_weiter(lq_url('konto.php'));
    }
}

lq_kopf('Konto', $u, 'konto');
?>
<section class="card schmal">
  <h1>Dein Konto</h1>
  <p>Angemeldet als <b><?= h($u['email']) ?></b></p>
  <p class="kleintext">Deine Fächer: <?= $u['faecher'] ? h(implode(', ', $u['faecher'])) : 'noch keine' ?></p>
</section>
<section class="card schmal">
  <h2>Passwort ändern</h2>
  <?php if ($fehler): ?><div class="banner bad" role="alert"><?= h($fehler) ?></div><?php endif; ?>
  <form method="post" class="formular">
    <?= lq_csrf_feld() ?>
    <input type="email" name="email" value="<?= h($u['email']) ?>" autocomplete="username" hidden>
    <label>Bisheriges Passwort
      <input type="password" name="alt" required autocomplete="current-password"></label>
    <label>Neues Passwort <small>(mindestens <?= LQ_MIN_PASSWORT ?> Zeichen)</small>
      <input type="password" name="passwort" required minlength="<?= LQ_MIN_PASSWORT ?>" autocomplete="new-password"></label>
    <label>Neues Passwort wiederholen
      <input type="password" name="wdh" required minlength="<?= LQ_MIN_PASSWORT ?>" autocomplete="new-password"></label>
    <button class="btn" type="submit">Passwort ändern</button>
  </form>
</section>
<?php lq_fuss();

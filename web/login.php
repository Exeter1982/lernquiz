<?php
require __DIR__ . '/inc/app.php';

if (lq_nutzer()) {
    lq_weiter(lq_url());
}

$fehler = '';
$email = '';
if (lq_ist_post()) {
    lq_csrf_pruefen();
    $email = lq_email_normal((string)($_POST['email'] ?? ''));
    $pw = (string)($_POST['passwort'] ?? '');
    if (lq_bremse_aktiv('ip', lq_ip(), 20, 15) || ($email !== '' && lq_bremse_aktiv('mail', $email, 8, 15))) {
        $fehler = 'Zu viele Fehlversuche. Bitte in 15 Minuten noch einmal versuchen.';
    } else {
        $u = $email !== '' ? lq_abfrage('SELECT * FROM nutzer WHERE email = ?', [$email])->fetch() : false;
        // Auch ohne passenden Nutzer einmal rechnen, damit die Antwortzeit nichts verrät
        $hash = ($u && $u['passwort'] !== null) ? $u['passwort'] : '$2y$10$uYoxfo9Lv0YXMPju7syR7.UoF7TydUJM8NurBCs0Bb.rhZVRIIMz.';
        $ok = password_verify($pw, $hash) && $u && $u['passwort'] !== null && !(int)$u['gesperrt'];
        if ($ok) {
            lq_bremse_loeschen('mail', $email);
            if (password_needs_rehash($u['passwort'], PASSWORD_DEFAULT)) {
                lq_abfrage('UPDATE nutzer SET passwort = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
            }
            lq_anmelden($u);
            lq_weiter(lq_url());
        }
        lq_bremse_merken('ip', lq_ip());
        if ($email !== '') {
            lq_bremse_merken('mail', $email);
        }
        $fehler = 'Mailadresse oder Passwort falsch, oder der Zugang ist nicht freigeschaltet.';
    }
}

lq_kopf('Anmelden');
?>
<section class="card schmal">
  <h1>Anmelden</h1>
  <p class="kleintext">Zugang nur auf Einladung. Den Link zum Festlegen deines Passworts bekommst du vom Admin.</p>
  <?php if ($fehler): ?><div class="banner bad" role="alert"><?= h($fehler) ?></div><?php endif; ?>
  <form method="post" class="formular">
    <?= lq_csrf_feld() ?>
    <label>Mailadresse
      <input type="email" name="email" value="<?= h($email) ?>" required autocomplete="username" autofocus></label>
    <label>Passwort
      <input type="password" name="passwort" required autocomplete="current-password"></label>
    <button class="btn" type="submit">Anmelden</button>
  </form>
  <p class="kleintext"><a href="<?= h(lq_url('passwort-vergessen.php')) ?>">Passwort vergessen?</a></p>
</section>
<?php lq_fuss();

<?php
require __DIR__ . '/inc/app.php';

$mailAktiv = !empty(lq_config()['mail_aktiv']);
$gesendet = false;
$fehler = '';

if ($mailAktiv && lq_ist_post()) {
    lq_csrf_pruefen();
    $email = lq_email_normal((string)($_POST['email'] ?? ''));
    if (lq_bremse_aktiv('vergessen-ip', lq_ip(), 5, 60) || lq_bremse_aktiv('vergessen-mail', $email, 3, 60)) {
        $fehler = 'Zu viele Anfragen. Bitte später noch einmal versuchen.';
    } else {
        lq_bremse_merken('vergessen-ip', lq_ip());
        lq_bremse_merken('vergessen-mail', $email);
        $u = lq_email_gueltig($email) ? lq_abfrage('SELECT * FROM nutzer WHERE email = ? AND gesperrt = 0', [$email])->fetch() : false;
        if ($u) {
            $zweck = $u['passwort'] === null ? 'einladung' : 'reset';
            lq_link_mailen($u, lq_link_erzeugen((int)$u['id'], $zweck), $zweck);
        }
        // Immer dieselbe Antwort: verrät nicht, welche Adressen freigeschaltet sind
        $gesendet = true;
    }
}

lq_kopf('Passwort vergessen');
?>
<section class="card schmal">
  <h1>Passwort vergessen</h1>
  <?php if (!$mailAktiv): ?>
    <p>Bitte frag beim Admin nach einem neuen Link. Damit legst du ein neues Passwort fest.</p>
  <?php elseif ($gesendet): ?>
    <div class="banner ok" role="status">Wenn die Adresse freigeschaltet ist, kommt gleich eine Mail mit einem Link.</div>
  <?php else: ?>
    <?php if ($fehler): ?><div class="banner bad" role="alert"><?= h($fehler) ?></div><?php endif; ?>
    <form method="post" class="formular">
      <?= lq_csrf_feld() ?>
      <label>Mailadresse
        <input type="email" name="email" required autocomplete="username" autofocus></label>
      <button class="btn" type="submit">Link anfordern</button>
    </form>
  <?php endif; ?>
  <p class="kleintext"><a href="<?= h(lq_url('login.php')) ?>">Zur Anmeldung</a></p>
</section>
<?php lq_fuss();

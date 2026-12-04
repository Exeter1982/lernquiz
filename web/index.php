<?php
require __DIR__ . '/inc/app.php';

$u = lq_login_noetig();
lq_kopf('Quiz', $u, '', ['csrf' => lq_csrf()]);
?>
<div id="app" aria-live="polite"><p class="kleintext">Fragen werden geladen …</p></div>
<noscript><div class="banner bad">Das Quiz braucht JavaScript.</div></noscript>
<?php lq_fuss(['assets/quiz.js?v=4']);

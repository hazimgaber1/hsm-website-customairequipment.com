<?php
require __DIR__ . '/inc/bootstrap.php';
$ok = true;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok() && post('website') === '') {
    $ok = spam_sender_score() < SPAM_ASK;
    $email = post('email', 160);
    if ($ok && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $ins = db()->prepare('INSERT OR IGNORE INTO subscribers (created_at, email) VALUES (?, ?)');
        $ins->execute([date('c'), strtolower($email)]);
        if ($ins->rowCount() > 0) {
            erp_track(['type' => 'signup', 'label' => 'Newsletter', 'email' => strtolower($email)]);
        }
    }
}
page_head(['title' => 'Subscribed', 'description' => 'Newsletter subscription.', 'path' => 'newsletter-submit', 'noindex' => true]);
?>
<section class="section"><div class="wrap notfound">
<?php if (!$ok): ?>
  <?= kicker('retry', 'not subscribed yet') ?>
  <h1>That didn't go through.</h1>
  <p class="lede">Please go back and enter your email again with JavaScript turned on, or email <a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a> and we'll add you.</p>
<?php else: ?>
  <?= kicker('ok', 'subscribed') ?>
  <h1>You're on the list.</h1>
  <p class="lede">One email a month with new guides and engineering notes. Unsubscribe any time by replying to it.</p>
<?php endif; ?>
  <p><a class="btn btn-primary" href="<?= e(url('')) ?>">Back to home</a></p>
</div></section>
<?php page_foot(false); ?>

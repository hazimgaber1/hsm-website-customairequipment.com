<?php
// Saves a quote request (with any 3D design) and emails it to the quote inbox set in the admin panel.
require __DIR__ . '/inc/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('contact'));
}
$fields = ['name' => 120, 'company' => 160, 'email' => 160, 'phone' => 40, 'role' => 60, 'project_type' => 80,
           'location' => 120, 'cfm' => 10, 'timeline' => 60, 'details' => 6000, 'source_page' => 60];
$in = [];
foreach ($fields as $k => $max) {
    $in[$k] = post($k, $max);
}
$design = post('design_json', 20000);
if ($design !== '' && json_decode($design) === null) {
    $design = '';
}

// Honeypot: bots fill the hidden "website" field. Pretend success.
if (post('website') !== '') {
    redirect(url('thank-you'));
}
$error = '';
if (!csrf_ok()) {
    $error = 'Your session expired. Please send the form again.';
} elseif ($in['name'] === '') {
    $error = 'Please enter your name.';
} elseif (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
    $error = 'Please enter a valid email address.';
} elseif (($_SESSION['last_quote'] ?? 0) > time() - 20) {
    $error = 'Please wait a few seconds before sending another request.';
}
if ($error) {
    $_SESSION['quote_error'] = $error;
    $_SESSION['quote_old'] = $in;
    redirect(url('contact'));
}

// Spam checks (inc/spam.php). A held request is saved but not sent on until the visitor answers one easy question.
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$answered = spam_answer_ok();
$text = spam_text_score($in);
$held = $answered ? $text >= SPAM_HOLD : post('check', 10) !== '' || $text + spam_sender_score() + spam_repeat_score($in, $ip) >= SPAM_ASK;
$row = [date('c'), $held ? 'spam' : 'new', $held ? 1 : 0, $in['name'], $in['company'], $in['email'], $in['phone'], $in['role'], $in['project_type'],
    $in['location'], (int) $in['cfm'] ?: null, $in['timeline'], $in['details'], $design ?: null, $in['source_page'], $ip];

if ($held && !$answered && empty($_SESSION['check']['held']) && spam_flooding($ip)) {
    spam_ask(0); // not saved; a right answer saves and sends it
    $_SESSION['quote_error'] = 'One quick check before we send this: please answer the question above the Send button.';
    $_SESSION['quote_old'] = $in;
    redirect(url('contact') . '#quote-form');
}

$id = (int) ($_SESSION['check']['held'] ?? 0);
$again = $id ? db()->prepare('UPDATE quotes SET created_at = ?, status = ?, held = ?, name = ?, company = ?, email = ?, phone = ?, role = ?, project_type = ?,
    location = ?, cfm = ?, timeline = ?, details = ?, design_json = ?, source_page = ?, ip = ? WHERE id = ? AND held = 1') : null;
if (!$again || !$again->execute([...$row, $id]) || $again->rowCount() === 0) {
    db()->prepare('INSERT INTO quotes (created_at, status, held, name, company, email, phone, role, project_type, location, cfm, timeline, details, design_json, source_page, ip)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($row);
    $id = (int) db()->lastInsertId();
}
unset($_SESSION['check']);

if ($held && !$answered) {
    spam_ask($id);
    $_SESSION['quote_error'] = 'One quick check before we send this: please answer the question above the Send button.';
    $_SESSION['quote_old'] = $in;
    redirect(url('contact') . '#quote-form');
}
$_SESSION['last_quote'] = time();
if (!$held) {
    quote_deliver($id);
}

redirect(url('thank-you'));

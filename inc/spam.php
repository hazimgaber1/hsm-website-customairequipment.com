<?php
// Spam checks for the public forms. No outside service is used.
//
// A form that looks automated, or whose text reads like spam, is held: saved in the admin panel under Spam with no
// email, no confirmation to the address given and no ERP lead. The visitor is asked one easy question, and a right
// answer sends the request on, so a real person who trips a check is never turned away. Held requests can also be
// released by hand (set any other status in the admin panel).

const SPAM_ASK = 2;             // points at which we ask the question
const SPAM_HOLD = 3;            // points from the text alone at which it is held even after a right answer
const SPAM_MIN_SECONDS = 3;     // nobody fills in the form faster than this
const SPAM_MAX_PER_HOUR = 5;    // requests from one address in an hour
const SPAM_KEEP_PER_DAY = 20;  // held requests saved from one address in a day; past that we only ask the question

/** Hidden fields for a public form: the honeypot, a signed time stamp, and a box that site.js fills in once a person uses the form. */
function spam_fields(): string
{
    $t = (string) time();
    return '<input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">'
        . '<input type="hidden" name="ft" value="' . e($t . '.' . spam_sign($t)) . '">'
        . '<input type="hidden" name="fk" value="">';
}

function spam_sign(string $t): string
{
    if (empty($_SESSION['form_key'])) {
        $_SESSION['form_key'] = bin2hex(random_bytes(16));
    }
    return substr(hash_hmac('sha256', $t, $_SESSION['form_key']), 0, 24);
}

/** Points for how the form was sent: too fast, no signed time, or never touched in a browser. */
function spam_sender_score(): int
{
    $ft = post('ft', 60);
    [$t, $sig] = array_pad(explode('.', $ft, 2), 2, '');
    if ($t === '' || !hash_equals(spam_sign($t), $sig)) {
        return 3;
    }
    $score = time() - (int) $t < SPAM_MIN_SECONDS ? 2 : 0;
    return $score + (hash_equals(strrev($sig), post('fk', 60)) ? 0 : 2);
}

/** Points for what was written. Airport, casino, crypto-mining and similar projects are real work here, so those words don't count. */
function spam_text_score(array $in): int
{
    $score = 0;
    $short = implode("\n", array_map(fn($k) => $in[$k] ?? '', ['name', 'company', 'phone', 'location']));
    $details = $in['details'] ?? '';
    $all = $short . "\n" . $details;

    if (preg_match('~https?://|www\.|</?[a-z]+[ >]|\[url~i', $short) || preg_match('~<a\s|\[url|\[link~i', $details)) {
        $score += 3;
    }
    // A sales pitch in the Name box: the Dec 29 2026 flood did this so our confirmation email would carry it to strangers.
    if (!spam_plain_name($in['name'] ?? '')) {
        $score += 3;
    }
    $links = preg_match_all('~https?://|www\.~i', $details);
    $score += $links >= 3 ? 2 : ($links ? 1 : 0);

    $phrases = '~\bseo\b|back-?links?\b|guest post|link building|domain authority|rank(ing)?s? (higher )?(on|in) google|(first|1st|top) page of google'
        . '|website traffic|organic traffic|web ?site (re)?design|web design (service|company|agency)|mobile app development|explainer video|digital marketing'
        . '|social media (marketing|management)|email (list|marketing|blast)|bulk email|contact form (submission|blast|marketing|message)|make money online|passive income'
        . '|(bitcoin|crypto|forex)\w* (invest|trad)\w*|investment opportunit|business loan|working capital|merchant cash|\bviagra\b|\bcialis\b|online pharmacy|\bporn|dating site|sexy? (girl|women)'
        . '|telegram|t\.me/|bit\.ly|tinyurl|to unsubscribe|opt[- ]?out of (future|further)~i';
    $score += 2 * min(3, preg_match_all($phrases, $all));

    // Mostly in an alphabet this site is not written in.
    $letters = preg_match_all('~\p{L}~u', $all);
    if ($letters > 0 && preg_match_all('~[\p{Cyrillic}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Arabic}\p{Hebrew}\p{Thai}]~u', $all) / $letters > 0.3) {
        $score += 2;
    }
    // Random letters, such as "qXvTbLmRwYzKp": one long word that keeps switching between small and capital letters.
    foreach (['name', 'company', 'location', 'details'] as $k) {
        $v = $in[$k] ?? '';
        if (preg_match('~^\p{L}{10,}$~u', $v) && preg_match_all('~\p{Ll}\p{Lu}~u', $v) >= 3) {
            $score += 2;
        }
    }
    return $score;
}

/** False when the Name box holds a sentence rather than a name. */
function spam_plain_name(string $name): bool
{
    return mb_strlen($name) <= 60 && !preg_match('~[!?:]|//|www\.|\d{4,}~i', $name);
}

/** True when this address already filled its share of the held list today, so a flood can't bury real people in it. */
function spam_flooding(string $ip): bool
{
    $s = db()->prepare('SELECT COUNT(*) FROM quotes WHERE ip = ? AND held = 1 AND created_at >= ?');
    $s->execute([$ip, date('c', time() - 86400)]);
    return (int) $s->fetchColumn() >= SPAM_KEEP_PER_DAY;
}

/** Points for repeats: many requests from one address, or the same text already sent under other emails. */
function spam_repeat_score(array $in, string $ip): int
{
    $score = 0;
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        $s = db()->prepare('SELECT COUNT(*) FROM quotes WHERE ip = ? AND created_at >= ?');
        $s->execute([$ip, date('c', time() - 3600)]);
        $score += (int) $s->fetchColumn() >= SPAM_MAX_PER_HOUR ? 2 : 0;
    }
    if (mb_strlen($in['details'] ?? '') >= 30) {
        $s = db()->prepare('SELECT COUNT(DISTINCT email) FROM quotes WHERE details = ? AND email <> ? AND created_at >= ?');
        $s->execute([$in['details'], $in['email'], date('c', time() - 30 * 86400)]);
        $score += (int) $s->fetchColumn() >= 2 ? 2 : 0;
    }
    return $score;
}

/** Sets a new question for this visitor and returns nothing; contact.php shows it. */
function spam_ask(int $heldId): void
{
    $a = random_int(2, 9);
    $b = random_int(2, 9);
    $_SESSION['check'] = ['q' => "What is $a plus $b?", 'a' => $a + $b, 'held' => $heldId];
}

/** True when this visitor was asked a question and got it right. */
function spam_answer_ok(): bool
{
    return isset($_SESSION['check']['a']) && post('check', 10) === (string) $_SESSION['check']['a'];
}

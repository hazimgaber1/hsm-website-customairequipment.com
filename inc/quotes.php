<?php
// Sending a saved quote request on: email to the quote inbox, confirmation to the sender, lead in the ERP.

function quote_deliver(int $id): void
{
    $s = db()->prepare('SELECT * FROM quotes WHERE id = ?');
    $s->execute([$id]);
    $q = $s->fetch();
    if (!$q) {
        return;
    }
    $q = array_map(fn($v) => (string) $v, $q);
    $design = $q['design_json'] !== '' ? (json_decode($q['design_json'], true) ?: []) : null;

    $lines = ["New quote request #$id", ''];
    foreach (['name', 'company', 'email', 'phone', 'role', 'project_type', 'location', 'cfm', 'timeline', 'details'] as $k) {
        if ($q[$k] !== '') {
            $lines[] = ucfirst(str_replace('_', ' ', $k)) . ': ' . $q[$k];
        }
    }
    if ($design !== null) {
        $lines[] = '';
        $lines[] = '3D design: ' . ($design['summary'] ?? '');
        foreach ($design['sections'] ?? [] as $i => $sec) {
            $lines[] = '  ' . ($i + 1) . '. ' . $sec;
        }
    }
    $lines[] = '';
    $lines[] = 'Open in the admin panel: ' . abs_url('admin/quote?id=' . $id);
    send_mail(setting('quote_email'), 'Quote request #' . $id . ' from ' . $q['name'], implode("\n", $lines), $q['email']);
    send_mail($q['email'], 'We received your request', (spam_plain_name($q['name']) ? "Hi {$q['name']}" : 'Hello') . ",\n\nThanks for contacting " . setting('company_name') . ". An application engineer will call you within one business day.\n\nYour reference number is #$id.\n\n" . setting('company_name') . "\n" . setting('phone'));

    // Copy to the HSM ERP CRM as a lead (the email above stays the main notification).
    $extra = [];
    foreach (['company', 'role', 'project_type', 'location', 'cfm', 'timeline'] as $k) {
        if ($q[$k] !== '') {
            $extra[] = ucfirst(str_replace('_', ' ', $k)) . ': ' . $q[$k];
        }
    }
    if ($design !== null) {
        $extra[] = '3D design: ' . ($design['summary'] ?? 'attached in the admin panel');
    }
    $extra[] = 'Quote #' . $id . ': ' . abs_url('admin/quote?id=' . $id);
    erp_track(['type' => 'lead', 'label' => 'Quote request', 'name' => $q['name'], 'email' => $q['email'], 'phone' => $q['phone'],
        'message' => implode("\n", $extra) . ($q['details'] !== '' ? "\n\n" . $q['details'] : ''), 'path' => '/' . ltrim($q['source_page'] ?: 'contact', '/')]);
}

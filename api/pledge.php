<?php
/* Records a direct bank transfer the donor says they have made, and tells the giving desk. */
require __DIR__ . '/../private/lib.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Method not allowed.', 405);

$in = read_json();
$ref = strtoupper(trim($in['reference'] ?? ''));
if (!preg_match('/^CPSG-\d{6}-\d{4}$/', $ref)) fail('That transfer reference is not valid.');

$currency = array_key_exists($in['currency'] ?? '', currencies()) ? $in['currency'] : 'NGN';
if ($currency === 'NGN' && !account_for('NGN')) fail('Bank transfer is not available.', 404);
$amount = (int) ($in['amount'] ?? 0);
if ($amount < min_for($currency)) fail('The minimum gift is ' . money(min_for($currency), $currency) . '.');
if ($amount > max_for($currency)) fail('For gifts above ' . money(max_for($currency), $currency) . ', please contact the giving desk.');
$first = clean($in['first_name'] ?? '', 80);
$last = clean($in['last_name'] ?? '', 80);
$email = filter_var(trim($in['email'] ?? ''), FILTER_VALIDATE_EMAIL);
if ($first === '' || $last === '' || !$email) fail('Please enter your name and a valid email address.');
$existing = gift_get($ref);
if ($existing) {
    // Same donor pressing the button twice: nothing more to do.
    if ($existing['email'] === strtolower($email)) json_out(['ok' => true, 'reference' => $ref]);
    // Two donors drew the same reference on the same day: keep both, flag the second.
    $ref .= '-B';
    if (gift_get($ref)) fail('Please contact the giving desk with your transfer details.', 409);
}
$funds = cfg('funds');
$in_honour = !empty($in['in_honour']);

$gift = [
    'reference' => $ref,
    'status' => 'pledged',
    'frequency' => ($in['frequency'] ?? '') === 'monthly' ? 'monthly' : 'once',
    'currency' => $currency,
    'amount_net' => $amount,
    'amount_total' => $amount,
    'cover_fee' => 0,
    'fund' => array_key_exists($in['fund'] ?? '', $funds) ? $in['fund'] : 'general',
    'first_name' => $first,
    'last_name' => $last,
    'email' => strtolower($email),
    'phone' => clean($in['phone'] ?? '', 30),
    'organisation' => clean($in['organisation'] ?? '', 160),
    'anonymous' => !empty($in['anonymous']) ? 1 : 0,
    'updates' => !empty($in['updates']) ? 1 : 0,
    'in_honour' => $in_honour ? 1 : 0,
    'honour_name' => $in_honour ? clean($in['honour_name'] ?? '', 120) : '',
    'honour_email' => $in_honour ? (filter_var(trim($in['honour_email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '') : '',
    'honour_message' => $in_honour ? clean($in['honour_message'] ?? '', 400) : '',
    'method' => 'transfer',
];
gift_insert($gift);
send_gift_emails(gift_get($ref));
json_out(['ok' => true, 'reference' => $ref]);

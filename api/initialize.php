<?php
/* Starts a Paystack payment and returns the secure checkout URL.
   One-off gifts: a normal transaction. Monthly gifts: the transaction carries a plan, so Paystack
   charges the first month now and sets up the subscription. */
require __DIR__ . '/../private/lib.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Method not allowed.', 405);
if (!cfg('paystack_enabled', true)) fail('Card payments are not available yet. Please use the bank transfer details.', 503);

$in = read_json();
$funds = cfg('funds');

$frequency = ($in['frequency'] ?? '') === 'monthly' ? 'monthly' : 'once';
$amount = (int) ($in['amount'] ?? 0);
if (($in['currency'] ?? 'NGN') !== 'NGN') fail('Card payments are in naira only. For other currencies, please use bank transfer.');
if ($amount < min_for('NGN')) fail('The minimum gift is ' . naira(min_for('NGN')) . '.');
if ($amount > max_for('NGN')) fail('For gifts above ' . naira(max_for('NGN')) . ', please contact the giving desk.');
$cover = !empty($in['cover_fee']);
$total = $cover ? gross_up($amount) : $amount;
$fund = array_key_exists($in['fund'] ?? '', $funds) ? $in['fund'] : 'general';

$first = clean($in['first_name'] ?? '', 80);
$last = clean($in['last_name'] ?? '', 80);
$email = filter_var(trim($in['email'] ?? ''), FILTER_VALIDATE_EMAIL);
if ($first === '' || $last === '') fail('Please enter your first and last name.');
if (!$email) fail('Please enter a valid email address for your receipt.');

$in_honour = !empty($in['in_honour']);
$honour_name = $in_honour ? clean($in['honour_name'] ?? '', 120) : '';
$honour_email = $in_honour ? (filter_var(trim($in['honour_email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '') : '';
if ($in_honour && $honour_name === '') fail('Add the name of the person you are honouring.');

$gift = [
    'reference' => new_reference(),
    'status' => 'pending',
    'frequency' => $frequency,
    'amount_net' => $amount,
    'amount_total' => $total,
    'cover_fee' => $cover ? 1 : 0,
    'fund' => $fund,
    'first_name' => $first,
    'last_name' => $last,
    'email' => strtolower($email),
    'phone' => clean($in['phone'] ?? '', 30),
    'organisation' => clean($in['organisation'] ?? '', 160),
    'anonymous' => !empty($in['anonymous']) ? 1 : 0,
    'updates' => !empty($in['updates']) ? 1 : 0,
    'in_honour' => $in_honour ? 1 : 0,
    'honour_name' => $honour_name,
    'honour_email' => $honour_email,
    'honour_message' => $in_honour ? clean($in['honour_message'] ?? '', 400) : '',
    'method' => 'paystack',
];

$payload = [
    'email' => $gift['email'],
    'amount' => $total * 100, // kobo
    'currency' => 'NGN',
    'reference' => $gift['reference'],
    'callback_url' => cfg('site_url') . '/thank-you.php',
    'metadata' => [
        'fund' => $fund,
        'frequency' => $frequency,
        'amount_net' => $amount,
        'cover_fee' => $cover,
        'cancel_action' => cfg('site_url') . '/give.html',
        'custom_fields' => [
            ['display_name' => 'Donor', 'variable_name' => 'donor', 'value' => "$first $last"],
            ['display_name' => 'Directed to', 'variable_name' => 'fund', 'value' => $funds[$fund]],
            ['display_name' => 'Frequency', 'variable_name' => 'frequency', 'value' => $frequency],
        ],
    ],
];
if ($gift['phone'] !== '') $payload['metadata']['custom_fields'][] = ['display_name' => 'Phone', 'variable_name' => 'phone', 'value' => $gift['phone']];
if ($in_honour) $payload['metadata']['custom_fields'][] = ['display_name' => 'In honour of', 'variable_name' => 'honour', 'value' => $honour_name];

if ($frequency === 'monthly') {
    $plan = plan_for($total);
    if (!$plan) fail('We could not set up the monthly gift just now. Please try again, or give once.', 502);
    $payload['plan'] = $plan;
    $gift['plan_code'] = $plan;
}

$res = paystack('POST', '/transaction/initialize', $payload);
if (empty($res['status']) || empty($res['data']['authorization_url'])) {
    fail('We could not open the secure checkout just now. Please try again in a moment.', 502);
}

gift_insert($gift);
json_out(['ok' => true, 'reference' => $gift['reference'], 'authorization_url' => $res['data']['authorization_url']]);

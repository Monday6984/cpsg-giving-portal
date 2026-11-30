<?php
/* Public settings for the checkout: payment mode, minimums, exchange rates and bank details. */
require __DIR__ . '/../private/lib.php';
$cur = [];
$accounts = [];
foreach (currencies() as $code => $c) {
    $a = account_for($code);
    $accounts[$code] = $a;
    $cur[$code] = ['rate' => $c['rate'], 'min' => min_for($code), 'max' => max_for($code), 'has_account' => (bool) $a];
}
json_out([
    'ok' => true,
    'paystack' => (bool) cfg('paystack_enabled', true),
    'min_amount' => min_naira(),
    'currencies' => $cur,
    'accounts' => $accounts,
    'bank' => $accounts['NGN'], // kept for older pages
]);

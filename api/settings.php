<?php
/* Public settings for the checkout: minimum gift and bank transfer details (if enabled). */
require __DIR__ . '/../private/lib.php';
$bank = cfg('bank');
json_out([
    'ok' => true,
    'min_amount' => (int) cfg('min_amount'),
    'paystack' => (bool) cfg('paystack_enabled', true),
    'bank' => !empty($bank['account_number']) ? $bank : null,
]);

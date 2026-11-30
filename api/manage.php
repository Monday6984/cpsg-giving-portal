<?php
/* Sends a monthly donor to Paystack's page for updating their card or cancelling. */
require __DIR__ . '/../private/lib.php';
$ref = $_GET['ref'] ?? '';
$sig = $_GET['sig'] ?? '';
$gift = ($ref && hash_equals(sign($ref), $sig)) ? gift_get($ref) : null;
$back = cfg('site_url') . '/thank-you.php?reference=' . rawurlencode($ref);

if (!$gift || $gift['frequency'] !== 'monthly') { header('Location: ' . cfg('site_url') . '/'); exit; }

$code = $gift['subscription_code'];
if (!$code && $gift['customer_code']) {
    // The subscription webhook may not have arrived yet: look it up.
    $c = paystack('GET', '/customer/' . rawurlencode($gift['customer_code']));
    foreach ($c['data']['subscriptions'] ?? [] as $s) {
        if (($s['plan']['plan_code'] ?? $s['plan'] ?? '') === $gift['plan_code'] || count($c['data']['subscriptions']) === 1) {
            $code = $s['subscription_code'];
            gift_update($ref, ['subscription_code' => $code]);
            break;
        }
    }
}
if ($code) {
    $l = paystack('GET', '/subscription/' . rawurlencode($code) . '/manage/link');
    if (!empty($l['data']['link'])) { header('Location: ' . $l['data']['link']); exit; }
}
header('Location: ' . $back . '&manage=unavailable');

<?php
/* Paystack webhook. Set this URL in Paystack Dashboard > Settings > API Keys & Webhooks:
   https://give.publicsecgov.org/api/webhook.php */
require __DIR__ . '/../private/lib.php';

$raw = file_get_contents('php://input');
$sig = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$sig || !hash_equals(hash_hmac('sha512', $raw, cfg('paystack_secret_key')), $sig)) {
    http_response_code(401);
    exit;
}
$evt = json_decode($raw, true);
$event = $evt['event'] ?? '';
$data = $evt['data'] ?? [];

db()->prepare('INSERT INTO events (event, reference, payload, received_at) VALUES (?, ?, ?, ?)')
    ->execute([$event, $data['reference'] ?? ($data['subscription_code'] ?? null), $raw, now()]);

try {
    switch ($event) {
        case 'charge.success':
            // Re-verify with Paystack before trusting it.
            $ref = $data['reference'] ?? '';
            $v = $ref ? paystack('GET', '/transaction/verify/' . rawurlencode($ref)) : null;
            if (!empty($v['status']) && !empty($v['data'])) apply_transaction($v['data']);
            break;

        case 'subscription.create':
            $code = $data['subscription_code'] ?? null;
            $plan = $data['plan']['plan_code'] ?? null;
            $cust = $data['customer']['customer_code'] ?? null;
            if ($code && $plan && $cust) {
                db()->prepare("UPDATE gifts SET subscription_code = ?, updated_at = ? WHERE plan_code = ? AND customer_code = ? AND parent_reference IS NULL AND subscription_code IS NULL")
                    ->execute([$code, now(), $plan, $cust]);
            }
            break;

        case 'subscription.disable':
        case 'subscription.not_renew':
            if (!empty($data['subscription_code'])) {
                db()->prepare("UPDATE gifts SET status = 'cancelled', updated_at = ? WHERE subscription_code = ? AND parent_reference IS NULL")
                    ->execute([now(), $data['subscription_code']]);
            }
            break;

        case 'invoice.payment_failed':
            $to = cfg('giving_desk_email');
            $who = $data['customer']['email'] ?? 'a donor';
            send_mail($to, 'Monthly gift payment failed', "A Stewards' Circle payment from $who failed. Paystack will retry and email them. Subscription: " . ($data['subscription']['subscription_code'] ?? '-'));
            break;
    }
} catch (Throwable $e) {
    error_log('Webhook error: ' . $e->getMessage());
}
http_response_code(200);
echo 'ok';

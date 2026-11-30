<?php
/* CPSG Giving Portal — shared server code. PHP 7.4+ with curl and pdo_sqlite. */

if (!file_exists(__DIR__ . '/config.php')) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'The giving portal is not configured yet.']);
    exit;
}
$GLOBALS['CFG'] = require __DIR__ . '/config.php';

function cfg($key, $default = null)
{
    return array_key_exists($key, $GLOBALS['CFG']) ? $GLOBALS['CFG'][$key] : $default;
}

/* ---------- Responses and input ---------- */

function json_out($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function fail($message, $status = 400)
{
    json_out(['ok' => false, 'error' => $message], $status);
}

function read_json()
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function clean($value, $max = 200)
{
    $value = trim(strip_tags((string) $value));
    $value = preg_replace('/\s+/u', ' ', $value);
    return mb_substr($value, 0, $max);
}

function h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function naira($n)
{
    return '₦' . number_format((float) $n, 0);
}

/* ---------- Money and currencies ---------- */

/* Currencies donors can choose. rate = naira per 1 unit; override in config.php ('fx_rates'). */
function currencies()
{
    static $list = null;
    if ($list) return $list;
    $list = [
        'NGN' => ['symbol' => '₦', 'name' => 'Nigerian naira', 'rate' => 1],
        'USD' => ['symbol' => '$', 'name' => 'US dollar', 'rate' => 1367],
        'GBP' => ['symbol' => '£', 'name' => 'British pound', 'rate' => 1793],
        'EUR' => ['symbol' => '€', 'name' => 'Euro', 'rate' => 1497],
        'CAD' => ['symbol' => 'C$', 'name' => 'Canadian dollar', 'rate' => 980],
    ];
    foreach ((array) cfg('fx_rates', []) as $code => $rate) {
        if (isset($list[$code]) && $rate > 0) $list[$code]['rate'] = (float) $rate;
    }
    return $list;
}

function min_naira()
{
    return (int) cfg('min_gift_ngn', 10000);
}

/* Smallest gift in a currency: the naira minimum converted and rounded up. */
function min_for($code)
{
    $c = currencies()[$code] ?? currencies()['NGN'];
    return $code === 'NGN' ? min_naira() : (int) ceil(min_naira() / $c['rate']);
}

function max_for($code)
{
    $max = (int) cfg('max_amount', 50000000);
    return $code === 'NGN' ? $max : (int) floor($max / currencies()[$code]['rate']);
}

function money($n, $code = 'NGN')
{
    $c = currencies()[$code] ?? currencies()['NGN'];
    return $c['symbol'] . number_format((float) $n, 0);
}

/* Bank account for a currency, or null if CPSG has none yet. NGN falls back to 'bank'. */
function account_for($code)
{
    $accts = (array) cfg('bank_accounts', []);
    $a = $accts[$code] ?? ($code === 'NGN' ? cfg('bank') : null);
    return (!empty($a['account_number'])) ? $a : null;
}

/* Paystack local fee: 1.5% + N100, N100 waived under N2,500, capped at N2,000.
   Returns what the donor pays so that CPSG receives $net in full. Mirrors grossUp() in giving.js. */
function gross_up($net)
{
    $net = (int) round($net);
    if ($net <= 0) return 0;
    $g = (int) ceil($net / 0.985);
    if ($g >= 2500) $g = (int) ceil(($net + 100) / 0.985);
    if ($g - $net > 2000) $g = $net + 2000;
    return $g;
}

function new_reference()
{
    return 'CPSG-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function sign($value)
{
    return substr(hash_hmac('sha256', $value, cfg('app_secret')), 0, 32);
}

/* ---------- Database ---------- */

function db()
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $path = cfg('db_path');
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0750, true);
    $pdo = new PDO('sqlite:' . $path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode=WAL');
    $pdo->exec('CREATE TABLE IF NOT EXISTS gifts (
        reference TEXT PRIMARY KEY,
        parent_reference TEXT,
        status TEXT NOT NULL,            -- pending, paid, failed, pledged, received, cancelled
        frequency TEXT NOT NULL,         -- once, monthly
        amount_net INTEGER NOT NULL,     -- naira CPSG intends to receive
        amount_total INTEGER NOT NULL,   -- naira the donor pays
        cover_fee INTEGER DEFAULT 0,
        fund TEXT, first_name TEXT, last_name TEXT, email TEXT, phone TEXT, organisation TEXT,
        anonymous INTEGER DEFAULT 0, updates INTEGER DEFAULT 0,
        in_honour INTEGER DEFAULT 0, honour_name TEXT, honour_email TEXT, honour_message TEXT,
        method TEXT, channel TEXT, card_last4 TEXT,
        plan_code TEXT, subscription_code TEXT, customer_code TEXT,
        emails_sent INTEGER DEFAULT 0,
        paid_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS gifts_email ON gifts(email)');
    $cols = array_column($pdo->query('PRAGMA table_info(gifts)')->fetchAll(), 'name');
    if (!in_array('currency', $cols, true)) $pdo->exec("ALTER TABLE gifts ADD COLUMN currency TEXT NOT NULL DEFAULT 'NGN'");
    $pdo->exec('CREATE TABLE IF NOT EXISTS plans (amount_kobo INTEGER PRIMARY KEY, plan_code TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS events (id INTEGER PRIMARY KEY AUTOINCREMENT, event TEXT, reference TEXT, payload TEXT, received_at TEXT)');
    return $pdo;
}

function now()
{
    return gmdate('Y-m-d H:i:s');
}

function gift_get($reference)
{
    $st = db()->prepare('SELECT * FROM gifts WHERE reference = ?');
    $st->execute([$reference]);
    return $st->fetch() ?: null;
}

function gift_insert(array $g)
{
    $g['created_at'] = $g['updated_at'] = now();
    $cols = array_keys($g);
    $sql = 'INSERT INTO gifts (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    db()->prepare($sql)->execute(array_values($g));
}

function gift_update($reference, array $fields)
{
    $fields['updated_at'] = now();
    $set = implode(',', array_map(function ($c) { return "$c = ?"; }, array_keys($fields)));
    $vals = array_values($fields);
    $vals[] = $reference;
    db()->prepare("UPDATE gifts SET $set WHERE reference = ?")->execute($vals);
}

/* ---------- Paystack ---------- */

function paystack($method, $path, $body = null)
{
    $ch = curl_init(rtrim(cfg('paystack_api', 'https://api.paystack.co'), '/') . $path);
    $headers = ['Authorization: Bearer ' . cfg('paystack_secret_key'), 'Cache-Control: no-cache'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false) {
        error_log('Paystack request failed: ' . $err);
        return ['status' => false, 'message' => 'Could not reach Paystack.', 'http' => 0];
    }
    $res = json_decode($raw, true) ?: ['status' => false, 'message' => 'Unexpected response from Paystack.'];
    $res['http'] = $code;
    if (empty($res['status'])) error_log('Paystack ' . $method . ' ' . $path . ' -> ' . $code . ' ' . ($res['message'] ?? ''));
    return $res;
}

/* Monthly plans have a fixed amount, so we keep one plan per amount and reuse it. */
function plan_for($amount_naira)
{
    $kobo = (int) $amount_naira * 100;
    $st = db()->prepare('SELECT plan_code FROM plans WHERE amount_kobo = ?');
    $st->execute([$kobo]);
    if ($code = $st->fetchColumn()) return $code;

    $res = paystack('POST', '/plan', [
        'name' => "Stewards' Circle " . naira($amount_naira) . ' monthly',
        'interval' => 'monthly',
        'amount' => $kobo,
        'currency' => 'NGN',
        'description' => 'Monthly gift to the Centre for Public Sector Governance',
        'send_invoices' => true,
        'send_sms' => false,
    ]);
    if (empty($res['status']) || empty($res['data']['plan_code'])) return null;
    db()->prepare('INSERT OR REPLACE INTO plans (amount_kobo, plan_code) VALUES (?, ?)')->execute([$kobo, $res['data']['plan_code']]);
    return $res['data']['plan_code'];
}

/* Apply a verified Paystack transaction to our records. Safe to call more than once. */
function apply_transaction(array $tx)
{
    $ref = $tx['reference'] ?? '';
    if ($ref === '') return null;
    $gift = gift_get($ref);
    $paid = ($tx['status'] ?? '') === 'success';
    $fields = [
        'status' => $paid ? 'paid' : (($tx['status'] ?? '') === 'failed' || ($tx['status'] ?? '') === 'abandoned' ? 'failed' : 'pending'),
        'channel' => $tx['channel'] ?? null,
        'card_last4' => $tx['authorization']['last4'] ?? null,
        'customer_code' => $tx['customer']['customer_code'] ?? null,
        'paid_at' => $paid ? ($tx['paid_at'] ?? now()) : null,
        'method' => 'paystack',
    ];
    if (!empty($tx['plan']) && is_array($tx['plan']) && !empty($tx['plan']['plan_code'])) $fields['plan_code'] = $tx['plan']['plan_code'];
    elseif (!empty($tx['plan']) && is_string($tx['plan'])) $fields['plan_code'] = $tx['plan'];

    if ($gift) {
        if ($gift['status'] === 'paid' && !$paid) return gift_get($ref); // never downgrade a paid gift
        gift_update($ref, $fields);
    } else {
        // A renewal charge on a monthly gift, or a payment made outside this portal.
        $meta = $tx['metadata'] ?? [];
        if (is_string($meta)) $meta = json_decode($meta, true) ?: [];
        $amount = (int) round(($tx['amount'] ?? 0) / 100);
        $parent = null;
        if (!empty($fields['plan_code']) && !empty($fields['customer_code'])) {
            $st = db()->prepare("SELECT * FROM gifts WHERE plan_code = ? AND customer_code = ? AND parent_reference IS NULL ORDER BY created_at LIMIT 1");
            $st->execute([$fields['plan_code'], $fields['customer_code']]);
            $parent = $st->fetch() ?: null;
        }
        gift_insert(array_merge([
            'reference' => $ref,
            'parent_reference' => $parent['reference'] ?? null,
            'frequency' => $parent ? 'monthly' : 'once',
            'amount_net' => $parent['amount_net'] ?? $amount,
            'amount_total' => $amount,
            'cover_fee' => $parent['cover_fee'] ?? 0,
            'fund' => $parent['fund'] ?? ($meta['fund'] ?? 'general'),
            'first_name' => $parent['first_name'] ?? ($tx['customer']['first_name'] ?? ''),
            'last_name' => $parent['last_name'] ?? ($tx['customer']['last_name'] ?? ''),
            'email' => $parent['email'] ?? ($tx['customer']['email'] ?? ''),
            'emails_sent' => $parent ? 1 : 0, // renewals: Paystack's own receipt is enough
        ], $fields));
    }
    $gift = gift_get($ref);
    if ($paid && $gift && !(int) $gift['emails_sent']) {
        send_gift_emails($gift);
        gift_update($ref, ['emails_sent' => 1]);
        $gift['emails_sent'] = 1;
    }
    return $gift;
}

/* ---------- Email ---------- */

function send_mail($to, $subject, $text)
{
    if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $headers = 'From: ' . cfg('mail_from') . "\r\n" .
        'Reply-To: ' . cfg('giving_desk_email') . "\r\n" .
        "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $text, $headers);
}

function send_gift_emails(array $g)
{
    $funds = cfg('funds');
    $fund = $funds[$g['fund']] ?? $g['fund'];
    $code = $g['currency'] ?? 'NGN';
    $amount = money($g['amount_total'], $code) . ($g['frequency'] === 'monthly' ? ' every month' : '');
    $acct = account_for($code);
    $name = trim($g['first_name'] . ' ' . $g['last_name']);

    // Giving desk notification
    $lines = [
        'New gift received' . ($g['status'] === 'pledged' ? ' (bank transfer pledge: confirm when the money arrives)' : ''),
        ($g['status'] === 'pledged' && !$acct ? "ACTION NEEDED: this donor is giving in $code and needs transfer instructions. Please email them the account details and reference.\n" : ''),
        '',
        'Reference: ' . $g['reference'],
        'Amount: ' . $amount . ($g['cover_fee'] ? ' (includes processing fee; net ' . naira($g['amount_net']) . ')' : '') .
            ($code !== 'NGN' ? ' (about ' . naira($g['amount_total'] * currencies()[$code]['rate']) . ')' : ''),
        'Directed to: ' . $fund,
        'Donor: ' . $name . ($g['anonymous'] ? ' (wishes to stay anonymous)' : ''),
        'Email: ' . $g['email'],
        'Phone: ' . ($g['phone'] ?: '-'),
        'Organisation: ' . ($g['organisation'] ?: '-'),
        'Impact updates: ' . ($g['updates'] ? 'yes' : 'no'),
    ];
    if ($g['in_honour']) $lines[] = 'In honour of: ' . $g['honour_name'] . ($g['honour_email'] ? ' <' . $g['honour_email'] . '>' : '');
    send_mail(cfg('giving_desk_email'), 'New gift ' . $g['reference'] . ' - ' . $amount, implode("\n", $lines));

    if ($g['status'] === 'pledged') {
        if (cfg('send_donor_thanks')) {
            $head = "Dear {$g['first_name']},\n\nThank you for your gift to the Centre for Public Sector Governance.\n\n" .
                "Amount: $amount" . ($g['frequency'] === 'monthly' ? ' (by standing order)' : '') . "\nDirected to: $fund\nReference: {$g['reference']}\n\n";
            if ($acct) {
                $lines2 = "Bank: {$acct['bank_name']}\nAccount name: {$acct['account_name']}\nAccount number: {$acct['account_number']}\n";
                foreach (['swift' => 'SWIFT / BIC', 'iban' => 'IBAN', 'sort_code' => 'Sort code'] as $k => $label) {
                    if (!empty($acct[$k])) $lines2 .= "$label: {$acct[$k]}\n";
                }
                $body = $head . "We have noted your bank transfer and will email you again once it arrives. If you have not sent it yet, please use these details and the reference above:\n\n" . $lines2;
            } else {
                $body = $head . "Our giving desk will email you the transfer instructions for your $code gift shortly, usually within one working day. Please quote the reference above when you transfer.\n";
            }
            send_mail($g['email'], 'Thank you for your gift to CPSG', $body . "\nWith gratitude,\nCentre for Public Sector Governance\n" . cfg('site_url'));
        }
        return;
    }

    if (cfg('send_donor_thanks')) {
        $body = "Dear {$g['first_name']},\n\nThank you for your gift of $amount to the Centre for Public Sector Governance, directed to: $fund.\n\n" .
            ($g['frequency'] === 'monthly' ? "You are now part of the Stewards' Circle. Paystack will email a receipt each month, and you can change or cancel your gift at any time from the link on your thank-you page or in those emails.\n\n" : '') .
            "Your gift helps us train public servants, publish practical research and support the boards that run our institutions. We will send you short updates on what it makes possible.\n\nReference: {$g['reference']}\n\nWith gratitude,\nCentre for Public Sector Governance\n" . cfg('site_url');
        send_mail($g['email'], 'Thank you for investing in CPSG', $body);
    }

    if ($g['in_honour'] && $g['honour_email'] && cfg('send_honour_cards')) {
        $from = $g['anonymous'] ? 'A friend' : $g['first_name'] . ' ' . $g['last_name'];
        $body = "Dear {$g['honour_name']},\n\n$from has made a gift to the Centre for Public Sector Governance in your honour.\n\n" .
            ($g['honour_message'] ? "Their message:\n\"{$g['honour_message']}\"\n\n" : '') .
            "The gift supports training, research and advisory work that strengthens Nigeria's public institutions.\n\nCentre for Public Sector Governance\n" . cfg('site_url');
        send_mail($g['honour_email'], 'A gift to CPSG in your honour', $body);
    }
}

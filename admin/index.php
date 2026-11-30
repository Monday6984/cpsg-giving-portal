<?php
/* Giving desk: list gifts, export CSV, confirm bank transfers. Protected by a username and password set in private/config.php. */
require __DIR__ . '/../private/lib.php';

$user = $_SERVER['PHP_AUTH_USER'] ?? '';
$pass = $_SERVER['PHP_AUTH_PW'] ?? '';
// Some cPanel PHP setups only pass the raw header (see .htaccess).
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($user === '' && stripos($auth, 'basic ') === 0) {
    $pair = explode(':', (string) base64_decode(substr($auth, 6)), 2);
    $user = $pair[0];
    $pass = $pair[1] ?? '';
}
if (!cfg('admin_password_hash') || $user !== cfg('admin_user') || !password_verify($pass, cfg('admin_password_hash'))) {
    header('WWW-Authenticate: Basic realm="CPSG Giving Desk"');
    http_response_code(401);
    echo 'Sign in required.';
    exit;
}
header('X-Robots-Tag: noindex');
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
    $ref = $_POST['reference'] ?? '';
    $g = gift_get($ref);
    if ($g && $g['status'] === 'pledged' && ($_POST['action'] ?? '') === 'received') {
        gift_update($ref, ['status' => 'received', 'paid_at' => now()]);
        $g = gift_get($ref);
        if (cfg('send_donor_thanks')) {
            send_mail($g['email'], 'Your gift to CPSG has arrived',
                "Dear {$g['first_name']},\n\nYour bank transfer of " . money($g['amount_total'], $g['currency'] ?? 'NGN') . " (reference {$g['reference']}) has arrived. Thank you for investing in the Centre for Public Sector Governance.\n\nCentre for Public Sector Governance\n" . cfg('site_url'));
        }
    }
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?' . http_build_query(array_intersect_key($_GET, ['status' => 1, 'q' => 1])));
    exit;
}

$where = [];
$args = [];
$status = $_GET['status'] ?? '';
if (in_array($status, ['paid', 'pending', 'failed', 'pledged', 'received', 'cancelled'], true)) { $where[] = 'status = ?'; $args[] = $status; }
$q = trim($_GET['q'] ?? '');
if ($q !== '') { $where[] = '(reference LIKE ? OR email LIKE ? OR first_name LIKE ? OR last_name LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%", "%$q%"); }
$sql = 'SELECT * FROM gifts' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY created_at DESC LIMIT 2000';
$st = db()->prepare($sql);
$st->execute($args);
$rows = $st->fetchAll();
$funds = cfg('funds');

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cpsg-gifts-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    $cols = ['reference', 'parent_reference', 'status', 'frequency', 'currency', 'amount_net', 'amount_total', 'cover_fee', 'fund', 'first_name', 'last_name', 'email', 'phone', 'organisation', 'anonymous', 'updates', 'in_honour', 'honour_name', 'honour_email', 'method', 'channel', 'paid_at', 'created_at'];
    fputcsv($out, $cols);
    foreach ($rows as $r) fputcsv($out, array_map(function ($c) use ($r) { return $r[$c]; }, $cols));
    exit;
}

$tot = db()->query("SELECT
    COALESCE(SUM(CASE WHEN status IN ('paid','received') AND currency='NGN' THEN amount_net END),0) AS raised,
    COUNT(CASE WHEN status IN ('paid','received') THEN 1 END) AS gifts,
    COUNT(CASE WHEN frequency='monthly' AND parent_reference IS NULL AND status='paid' THEN 1 END) AS circle,
    COUNT(CASE WHEN status='pledged' THEN 1 END) AS pledges
    FROM gifts")->fetch();
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Giving desk | CPSG</title><meta name="robots" content="noindex">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800&display=swap">
<link rel="stylesheet" href="../assets/giving.css">
<style>
.desk{padding-block:32px 64px;display:grid;gap:24px}
.tiles{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}
.tile{background:#fff;border:1px solid var(--line);border-radius:10px;padding:18px}
.tile b{display:block;font-size:26px;color:var(--navy);font-variant-numeric:tabular-nums}
.tile span{color:var(--muted);font-size:14px}
.bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.bar input,.bar select{font-family:var(--font);padding:9px 12px;border:1.5px solid var(--line);border-radius:8px}
.tbl{overflow-x:auto;background:#fff;border:1px solid var(--line);border-radius:10px}
table{border-collapse:collapse;width:100%;font-size:14px;min-width:900px}
th,td{text-align:left;padding:10px 12px;border-bottom:1px solid var(--line);vertical-align:top}
th{background:var(--navy);color:#fff;font-size:12px;letter-spacing:.06em;text-transform:uppercase}
td.n{font-variant-numeric:tabular-nums;white-space:nowrap}
.pill{display:inline-block;padding:2px 9px;border-radius:99px;font-size:12px;font-weight:700;background:var(--mist);color:var(--navy)}
.pill.paid,.pill.received{background:#e3f3ea;color:#1f7a4d}.pill.pledged{background:#fff4dc;color:#7a5200}.pill.failed,.pill.cancelled{background:var(--crimson-tint);color:var(--crimson-dark)}
@media (max-width:760px){.tiles{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style></head>
<body class="checkout-page">
<header class="slim-header"><div class="wrap"><div class="left"><img src="../assets/cpsg-logo.png" alt="CPSG" width="170"><strong style="color:var(--navy)">Giving desk</strong></div><a class="back" href="../">View portal →</a></div></header>
<main class="wrap desk">
  <div class="tiles">
    <div class="tile"><b><?= naira($tot['raised']) ?></b><span>received in naira (net of fees)</span></div>
    <div class="tile"><b><?= (int) $tot['gifts'] ?></b><span>gifts received</span></div>
    <div class="tile"><b><?= (int) $tot['circle'] ?></b><span>Stewards' Circle members</span></div>
    <div class="tile"><b><?= (int) $tot['pledges'] ?></b><span>transfers to confirm</span></div>
  </div>
  <form class="bar" method="get">
    <input name="q" value="<?= h($q) ?>" placeholder="Search name, email or reference">
    <select name="status"><option value="">All statuses</option><?php foreach (['paid', 'pledged', 'received', 'pending', 'failed', 'cancelled'] as $s): ?><option <?= $s === $status ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
    <button class="btn btn--outline" style="padding:9px 18px">Filter</button>
    <a class="btn btn--primary" style="padding:9px 18px" href="?<?= h(http_build_query(['status' => $status, 'q' => $q, 'export' => 'csv'])) ?>">Export CSV</a>
  </form>
  <div class="tbl"><table>
    <thead><tr><th>Date</th><th>Reference</th><th>Donor</th><th>Gift</th><th>Fund</th><th>Method</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="n"><?= h(substr($r['paid_at'] ?: $r['created_at'], 0, 16)) ?></td>
        <td class="n"><?= h($r['reference']) ?><?= $r['parent_reference'] ? '<br><small>renewal</small>' : '' ?></td>
        <td><?= h($r['first_name'] . ' ' . $r['last_name']) ?><br><small><?= h($r['email']) ?></small><?= $r['anonymous'] ? '<br><small>anonymous</small>' : '' ?><?= $r['in_honour'] ? '<br><small>in honour of ' . h($r['honour_name']) . '</small>' : '' ?></td>
        <td class="n"><?= money($r['amount_total'], $r['currency'] ?? 'NGN') ?><?= $r['frequency'] === 'monthly' ? ' /mo' : '' ?><?= $r['cover_fee'] ? '<br><small>net ' . naira($r['amount_net']) . '</small>' : '' ?></td>
        <td><?= h($funds[$r['fund']] ?? $r['fund']) ?></td>
        <td><?= h($r['method'] === 'transfer' ? 'Bank transfer' : ($r['channel'] ?: 'Paystack')) ?></td>
        <td><span class="pill <?= h($r['status']) ?>"><?= h($r['status']) ?></span></td>
        <td><?php if ($r['status'] === 'pledged'): ?>
          <form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><input type="hidden" name="reference" value="<?= h($r['reference']) ?>"><input type="hidden" name="action" value="received"><button class="copy">Mark received</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8">No gifts yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</main>
</body></html>

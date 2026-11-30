<?php
/* Thank-you and receipt page. Paystack sends donors here with ?reference=... after checkout.
   Bank transfer pledges arrive with ?pledge=... */
require __DIR__ . '/private/lib.php';

$ref = $_GET['reference'] ?? ($_GET['trxref'] ?? '');
$pledge = $_GET['pledge'] ?? '';
$gift = null;
$state = 'notfound';

if ($ref !== '' && preg_match('/^[A-Za-z0-9._=-]{6,100}$/', $ref)) {
    $v = paystack('GET', '/transaction/verify/' . rawurlencode($ref));
    if (!empty($v['status']) && !empty($v['data'])) {
        $gift = apply_transaction($v['data']);
        $state = ($v['data']['status'] ?? '') === 'success' ? 'paid' : 'failed';
    } else {
        $gift = gift_get($ref);
        if ($gift) $state = $gift['status'] === 'paid' ? 'paid' : 'checking';
    }
} elseif ($pledge !== '' && preg_match('/^CPSG-\d{6}-\d{4}(-B)?$/', $pledge)) {
    $gift = gift_get($pledge);
    if ($gift) $state = 'pledged';
}

$funds = cfg('funds');
$monthly = $gift && $gift['frequency'] === 'monthly';
$first = $gift ? $gift['first_name'] : '';
$code = $gift['currency'] ?? 'NGN';
$amount = $gift ? money($gift['amount_total'], $code) : '';
$needs_details = $gift && $state === 'pledged' && !account_for($code);
$date = $gift ? date('j F Y', strtotime($gift['paid_at'] ?: $gift['created_at'])) : '';
$method = '';
if ($gift) {
    if ($gift['method'] === 'transfer') $method = 'Direct bank transfer';
    elseif ($gift['card_last4']) $method = 'Card ending ' . $gift['card_last4'];
    else $method = ucwords(str_replace('_', ' ', (string) $gift['channel'])) ?: 'Paystack';
}
$manage_url = $gift && $monthly ? 'api/manage.php?ref=' . rawurlencode($gift['reference']) . '&sig=' . sign($gift['reference']) : '';
$share_url = cfg('site_url') . '/';
$share_text = 'I just invested in better-governed public institutions with the Centre for Public Sector Governance. Join me:';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Thank you | Invest in CPSG</title>
<meta name="robots" content="noindex">
<link rel="icon" href="assets/cpsg-logo.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:ital,wght@0,400;0,500;0,600;0,700;0,800;1,400;1,500&display=swap">
<link rel="stylesheet" href="assets/giving.css">
</head>
<body class="checkout-page">
<header class="slim-header">
  <div class="wrap">
    <div class="left">
      <a class="brand" href="./"><img src="assets/cpsg-logo.png" alt="Centre for Public Sector Governance" width="352" height="94"></a>
      <a class="back" href="https://publicsecgov.org/">← Back to site</a>
    </div>
  </div>
</header>

<?php if ($state === 'paid' || $state === 'pledged'): ?>
<section class="thanks-hero">
  <div class="wrap">
    <h1>Thank you, <?= h($first) ?>.</h1>
    <?php if ($state === 'pledged'): ?>
      <?php if ($needs_details): ?>
      <p>We have noted your gift of <?= h($amount) ?>. Our giving desk will email you the transfer instructions shortly, usually within one working day.</p>
      <?php else: ?>
      <p>We have noted your bank transfer of <?= h($amount) ?>. The giving desk will confirm by email once it arrives.</p>
      <?php endif; ?>
    <?php elseif ($monthly): ?>
      <p>You have joined the Stewards' Circle. Your first gift of <?= h($amount) ?> is confirmed.</p>
    <?php else: ?>
      <p>Your gift of <?= h($amount) ?> is confirmed.</p>
    <?php endif; ?>
  </div>
</section>

<main class="wrap thanks">
  <section class="panel receipt">
    <h2><?= $state === 'pledged' ? 'Your pledge' : 'Your receipt' ?></h2>
    <dl class="review">
      <div><dt><?= $state === 'pledged' ? 'Reference' : 'Receipt no.' ?></dt><dd><?= h($gift['reference']) ?></dd></div>
      <div><dt>Date</dt><dd><?= h($date) ?></dd></div>
      <div><dt>Gift</dt><dd><?= h($amount . ($monthly ? ' monthly' : '')) ?></dd></div>
      <div><dt>Directed to</dt><dd><?= h($funds[$gift['fund']] ?? $gift['fund']) ?></dd></div>
      <div><dt>Method</dt><dd><?= h($method) ?></dd></div>
      <?php if ($gift['in_honour']): ?><div><dt>In honour of</dt><dd><?= h($gift['honour_name']) ?></dd></div><?php endif; ?>
      <?php if ($state === 'pledged'): ?><div class="status-pending"><dt>Status</dt><dd>Awaiting confirmation</dd></div><?php endif; ?>
    </dl>
    <div class="btns">
      <button type="button" class="btn btn--outline" onclick="window.print()">Print or save as PDF</button>
      <?php if ($manage_url && $state === 'paid'): ?><a class="btn btn--outline" href="<?= h($manage_url) ?>">Manage my gift</a><?php endif; ?>
    </div>
    <?php if (isset($_GET['manage'])): ?><p class="note" style="margin-top:14px">We could not open the management page just now. Use the link in your Paystack email, or contact <?= h(cfg('giving_desk_email')) ?>.</p><?php endif; ?>
  </section>

  <section class="panel next">
    <h2>What happens next</h2>
    <ol class="timeline">
      <?php if ($state === 'pledged'): ?>
        <?php if ($needs_details): ?><li><div><b>Transfer instructions by email</b><span>Usually within one working day</span></div></li><?php endif; ?>
        <li><div><b>We match your transfer</b><span>Usually within two working days</span></div></li>
        <li><div><b>Confirmation email</b><span>Sent once your gift arrives</span></div></li>
      <?php else: ?>
        <li><div><b>Receipt in your inbox</b><span>Within a minute</span></div></li>
        <?php if ($monthly): ?><li><div><b>Welcome to the Circle</b><span>A short welcome email</span></div></li><?php endif; ?>
      <?php endif; ?>
      <li><div><b>Impact updates</b><span>A short note each quarter</span></div></li>
    </ol>
    <div class="share">
      <b>Tell a colleague</b>
      <a href="https://wa.me/?text=<?= rawurlencode($share_text . ' ' . $share_url) ?>" target="_blank" rel="noopener">WhatsApp</a>
      <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?= rawurlencode($share_url) ?>" target="_blank" rel="noopener">LinkedIn</a>
      <button type="button" id="copy-link" data-url="<?= h($share_url) ?>">Copy link</button>
    </div>
  </section>
</main>

<?php elseif ($state === 'failed'): ?>
<main class="wrap" style="padding-block:64px">
  <div class="panel" style="max-width:640px;margin:0 auto;display:grid;gap:16px">
    <h1 style="font-size:28px">Your payment did not go through</h1>
    <p>No money has been taken. You can try again, use a different card, or choose bank transfer on Paystack's checkout.</p>
    <div><a class="btn btn--primary" href="give.html">Try again</a></div>
  </div>
</main>

<?php elseif ($state === 'checking'): ?>
<main class="wrap" style="padding-block:64px">
  <div class="panel" style="max-width:640px;margin:0 auto;display:grid;gap:16px">
    <h1 style="font-size:28px">We are confirming your payment</h1>
    <p>This can take a moment, especially for bank transfers. Refresh this page in a minute. You will also get an email receipt once it is confirmed.</p>
    <div><a class="btn btn--outline" href="">Refresh</a></div>
  </div>
</main>

<?php else: ?>
<main class="wrap" style="padding-block:64px">
  <div class="panel" style="max-width:640px;margin:0 auto;display:grid;gap:16px">
    <h1 style="font-size:28px">We could not find that gift</h1>
    <p>If you have just paid, check your email for the Paystack receipt, or contact <?= h(cfg('giving_desk_email')) ?> with your reference.</p>
    <div><a class="btn btn--primary" href="./">Back to Invest in CPSG</a></div>
  </div>
</main>
<?php endif; ?>

<script>
var c = document.getElementById('copy-link');
if (c) c.addEventListener('click', function () {
  var u = c.dataset.url;
  (navigator.clipboard ? navigator.clipboard.writeText(u) : Promise.reject()).then(function () { c.textContent = 'Link copied'; }, function () { prompt('Copy this link', u); });
});
</script>
</body>
</html>

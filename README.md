# CPSG Giving Portal — setup guide

Runs on the existing cPanel hosting for publicsecgov.org at a subdomain such as
**give.publicsecgov.org**. Needs PHP 7.4 or newer with the `curl` and `pdo_sqlite`
extensions (standard on cPanel). No database to create: gifts are kept in a small
SQLite file in `private/data/`.

## What is in the folder

| Path | What it is |
|---|---|
| `index.html` | Landing page (Invest in CPSG) |
| `give.html` | Checkout: amount, your details, payment |
| `thank-you.php` | Thank-you and receipt page (Paystack returns donors here) |
| `api/initialize.php` | Starts a Paystack payment (one-off, or monthly via a plan) |
| `api/webhook.php` | Receives Paystack events (payments, renewals, cancellations) |
| `api/manage.php` | Sends monthly donors to Paystack's page to change their card or cancel |
| `api/pledge.php` | Records a direct bank transfer a donor says they made |
| `api/settings.php` | Gives the checkout the minimum amount and bank details |
| `admin/` | Giving desk page: all gifts, CSV export, confirm bank transfers |
| `private/` | Settings, shared code and the database. Blocked from the web |
| `assets/` | Styles, scripts and logos |

## 1. Create the subdomain

cPanel > **Domains** (or Subdomains) > Create: `give.publicsecgov.org`.
Note its document root, e.g. `/home/USER/give.publicsecgov.org`.
Then cPanel > **SSL/TLS Status** > run AutoSSL so the subdomain has HTTPS.

## 2. Upload the files

Upload the contents of this folder into that document root (File Manager > Upload
the zip > Extract). Make sure the hidden `.htaccess` files came across, both the
one at the top level and the one in `private/`.

Check that `https://give.publicsecgov.org/private/config.sample.php` shows
**403 Forbidden**. If it loads, the `private/.htaccess` file is missing.

## Bank-transfer-only mode (while Paystack is under review)

In `private/config.php`, `'paystack_enabled' => false` hides card payment everywhere:
the checkout shows CPSG's bank details and a reference, the donor clicks "I have
sent the transfer", the giving desk and the donor both get an email, and staff
mark the gift as received at `/admin` once it shows in the bank statement.

When Paystack approves the account: add the keys, set `'paystack_enabled' => true`,
and do steps 4–6 below. Nothing else changes.

## 3. Add the settings

1. In `private/`, copy `config.sample.php` to `config.php`.
2. Paystack Dashboard > Settings > **API Keys & Webhooks**: copy the **test** secret
   and public keys into `config.php`.
3. Set `app_secret` to a long random string.
4. Set `giving_desk_email` and `mail_from` (create the giving@ mailbox in cPanel
   > Email Accounts so mail isn't marked as spam).
5. Bank transfer fallback: fill in `bank` or leave `account_number` empty to hide it.
6. Giving desk password: in cPanel > Terminal (or ask your host) run
   `php -r "echo password_hash('choose-a-password', PASSWORD_DEFAULT);"`
   and paste the result into `admin_password_hash`.
7. Folder permissions: `private/data` must be writable by PHP (755 is usually enough on cPanel).

## 4. Connect Paystack

Paystack Dashboard > Settings > API Keys & Webhooks:
- **Webhook URL:** `https://give.publicsecgov.org/api/webhook.php`
- **Callback URL:** `https://give.publicsecgov.org/thank-you.php`

Under Settings > Preferences, keep customer email receipts switched on.

## 5. Test in test mode

With the test keys, give once and monthly using Paystack's test cards
(https://paystack.com/docs/payments/test-payments). Check that:
- you land on the thank-you page with a receipt;
- the gift shows as **paid** in `https://give.publicsecgov.org/admin/`;
- the giving desk gets the notification email;
- "Manage my gift" opens Paystack's page for a monthly gift.

## 6. Go live

Swap the test keys in `config.php` for the **live** keys, and set the same webhook
URL on the Live tab in Paystack. Monthly plans are created automatically the first
time each amount is used; delete `private/data/giving.sqlite` before going live so
test gifts and test plans are not carried over.

## 7. Link it from the main site

Add "Donate" / "Invest in CPSG" to the WordPress menu, pointing at
`https://give.publicsecgov.org/`. The portal's own menu already links back to the
main site's About, What We Do, Membership, Media and Resources pages.

## Things to confirm with CPSG before launch

- Real costs for the "What your gift makes possible" amounts (index.html and
  `impact` in assets/giving.js). Remove the "Sample amounts" note when confirmed.
- Board-approved split for "Where your gift goes" (index.html: the donut gradient
  and legend). Remove the "Illustrative split" note when confirmed.
- The 400+ / 5 / 2 figures in "Why invest".
- PDF links for Case for support, Annual report, Audited accounts, Governance and policies.
- Bank details for the transfer fallback, and the giving email address.

## How the processing fee works

Paystack charges 1.5% + ₦100 on local payments (₦100 waived under ₦2,500, total
capped at ₦2,000). When a donor ticks "Add the processing fee", they pay enough
that CPSG receives the full amount: ₦25,000 becomes ₦25,483. The same formula
is in `assets/giving.js` (`grossUp`) and `private/lib.php` (`gross_up`); keep them
in step if Paystack changes its pricing.

## Currencies and minimums

Donors can give in NGN (default), USD, GBP, EUR and CAD. Card payments (Paystack)
are naira only; other currencies always go by bank transfer.

- Minimum gift: `min_gift_ngn` in config.php (default ₦10,000). Other currencies use
  the naira equivalent, rounded up (about $8, £6, €7, C$11 at 30 Nov 2026 rates).
- Exchange rates: `fx_rates` in config.php (naira per unit). Update them now and then.
- Foreign-currency accounts: add them under `bank_accounts` in config.php. Until a
  currency has an account, its donors are told the giving desk will email instructions,
  and the desk's notification email says ACTION NEEDED.

## Changing amounts or funds

- Preset amounts, impact lines and fund names: `assets/giving.js`.
- Fund names and minimum gift on the server: `private/config.php` (`funds`, `min_amount`).
  Fund keys must match in both files.

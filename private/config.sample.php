<?php
/*
 * CPSG Giving Portal — settings.
 * Copy this file to config.php (same folder) and fill in the values.
 * Never commit or share config.php: it holds the Paystack secret key.
 */
return [
    // Card payments through Paystack. Set to false to run in bank-transfer-only mode
    // (for example while the Paystack account is under review).
    'paystack_enabled' => true,

    // Paystack keys: Paystack Dashboard > Settings > API Keys & Webhooks.
    // Use the sk_test_/pk_test_ keys first, then swap to live keys at launch.
    'paystack_secret_key' => 'sk_test_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
    'paystack_public_key' => 'pk_test_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',

    // Public address of the portal, no trailing slash.
    'site_url' => 'https://give.publicsecgov.org',

    // Long random string used to sign "manage my gift" links. Generate one with:
    //   php -r "echo bin2hex(random_bytes(32));"
    'app_secret' => 'change-me-to-a-long-random-string',

    // Smallest gift, in naira. Other currencies use the naira equivalent, rounded up.
    'min_gift_ngn' => 10000,
    'max_amount'   => 50000000,

    // Naira per 1 unit of each foreign currency, used for minimums and the "about N..." line.
    // Update now and then (CBN official rate). Leave out to use the built-in defaults.
    'fx_rates' => [
        'USD' => 1367,
        'GBP' => 1793,
        'EUR' => 1497,
        'CAD' => 980,
    ],

    // Accounts for foreign-currency transfers. Fill one in to show its details at checkout;
    // until then, donors giving in that currency are told the giving desk will email instructions.
    'bank_accounts' => [
        // 'USD' => ['bank_name' => '', 'account_name' => '', 'account_number' => '', 'swift' => ''],
        // 'GBP' => ['bank_name' => '', 'account_name' => '', 'account_number' => '', 'swift' => '', 'iban' => '', 'sort_code' => ''],
    ],

    // Gift designations (keys must match assets/giving.js).
    'funds' => [
        'general'  => 'Where it is needed most',
        'training' => 'Training and capacity building',
        'research' => 'Research and publications',
        'events'   => 'Events and convening',
        'advisory' => 'Board advisory',
    ],

    // Emails. The giving desk is told about every gift and pledge.
    'giving_desk_email' => 'info@publicsecgov.org',
    'mail_from'         => 'CPSG Giving <giving@publicsecgov.org>',
    'send_donor_thanks' => true,   // CPSG thank-you email (Paystack also sends its own receipt)
    'send_honour_cards' => true,   // digital card to the person honoured, if an email was given

    // Direct bank transfer fallback. Leave account_number empty to hide this option.
    'bank' => [
        'bank_name'      => '',
        'account_name'   => '',
        'account_number' => '',
    ],

    // Giving desk admin page (/admin). Create the hash with:
    //   php -r "echo password_hash('your-password', PASSWORD_DEFAULT);"
    'admin_user'          => 'givingdesk',
    'admin_password_hash' => '',

    // SQLite database file. Keep it outside the web root if your hosting allows.
    'db_path' => __DIR__ . '/data/giving.sqlite',
];

<?php
/*
 * Imprimatur settings, all from the environment so the container needs no config files.
 */

use function Cake\Core\env;

$list = static fn (?string $value): array => array_values(array_filter(array_map(
    'trim',
    explode(',', (string)$value),
)));

return [
    'Imprimatur' => [
        // Public address of the site, for example https://www.example.com. Requests on the
        // public port must carry this host name. Empty means "don't check" (development only).
        'siteUrl' => env('SITE_URL', ''),

        // Address of the admin and agent API, for example https://admin.example.com.
        'adminUrl' => env('ADMIN_URL', ''),

        // Proxies whose X-Forwarded-For is believed (Nginx Proxy Manager). IPs or CIDR ranges.
        'trustedProxies' => $list(env('TRUSTED_PROXIES', '')),

        // Client networks allowed on the admin port. Loopback is always allowed, so the
        // container's own health check works.
        'adminAllowedNetworks' => $list(env(
            'ADMIN_ALLOWED_NETWORKS',
            '10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, fc00::/7',
        )),

        // Active theme (a folder in themes/).
        'theme' => env('THEME', 'bootstrap'),

        // How many pre-migration database copies to keep in DATA/backups.
        'backupsToKeep' => (int)env('BACKUPS_TO_KEEP', '10'),

        // Outgoing email (password resets): an SMTP URL such as
        // smtp://user:password@smtp.example.com:587?tls=true, and the sender address.
        // Without SMTP_URL there is no "forgot password" link; an Admin resets passwords.
        'mail' => [
            'enabled' => env('SMTP_URL', '') !== '',
            'from' => env('MAIL_FROM', ''),
        ],

        // Maps (the map component): the tile server a map's still image is made from at publish
        // and the live map loads from in the visitor's browser,
        // as an address with {z}, {x} and {y}, and the credit its data needs, shown under every
        // map. MAP_TILE_URL=none turns maps off (they become links to the places). Empty means the defaults.
        'mapTileUrl' => env('MAP_TILE_URL') ?: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
        'mapAttribution' => env('MAP_ATTRIBUTION') ?: '© OpenStreetMap contributors',
        'mapAttributionUrl' => env('MAP_ATTRIBUTION_URL') ?: 'https://www.openstreetmap.org/copyright',

        // Telegram notifications (changeset ready for review, published): a bot token from
        // @BotFather and the chat (a person, group or channel) it writes to. Off when unset.
        'telegram' => [
            'token' => env('TELEGRAM_BOT_TOKEN', ''),
            'chatId' => env('TELEGRAM_CHAT_ID', ''),
        ],

        // Payments (donations, tips…) through Stripe Checkout (Admin → Payments). The secret key (sk_live_…, or a
        // restricted key rk_… allowed to read products and prices and write Checkout Sessions;
        // sk_test_… for trying it out) and the signing secret (whsec_…) of the webhook endpoint
        // pointing at <SITE_URL>/_stripe/webhook. Off while the key is unset.
        'stripe' => [
            'secretKey' => env('STRIPE_SECRET_KEY', ''),
            'webhookSecret' => env('STRIPE_WEBHOOK_SECRET', ''),
            // Checkout Sessions per visitor address (IPv6: per /64) per 20 minutes.
            'checkoutLimit' => 10,
        ],

        // The contact form's spam guard (App\Contact\SpamGuard). Not environment variables:
        // change them here if spam gets through or people get stopped.
        'contact' => [
            // Proof of work (ALTCHA, PBKDF2/SHA-256): iterations per attempt, and the range the
            // secret answer is drawn from. About a second or two on a phone.
            'powCost' => 5000,
            'powCounterMin' => 5000,
            'powCounterMax' => 10000,
            // How long a challenge stays valid (seconds), and the least time between getting
            // one and sending the form.
            'challengeTtl' => 3600,
            'minFillSeconds' => 3,
            // Submissions per sender address (IPv6: per /64) per window (seconds).
            'rateLimit' => 5,
            'rateWindow' => 3600,
        ],

        // The nightly database copy: when (HH:MM, container time zone, TZ), and how many to keep.
        'nightlyBackupAt' => env('NIGHTLY_BACKUP_AT', '03:30'),
        'nightlyBackupsToKeep' => (int)env('NIGHTLY_BACKUPS_TO_KEEP', '14'),
    ],
];

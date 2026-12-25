<?php
declare(strict_types=1);

namespace App\Service;

use App\Site\Languages;
use Cake\Datasource\FactoryLocator;
use InvalidArgumentException;

/**
 * Site settings with defaults. Known names only, so a typo can't create a setting.
 */
class SettingsService
{
    public const DEFAULTS = [
        'site_name' => 'Imprimatur',
        'site_tagline' => '',
        'footer_text' => '',
        // The site's languages, the main one first: "en, fr" (App\Site\Languages).
        'languages' => Languages::DEFAULT,
        // The site's name, tagline and footer in its other languages, as JSON:
        // {"fr": {"site_name": "…"}}. One left out is the main language's. SettingsService::site().
        'site_texts' => '',
        // '1': a person's own changeset must be published by someone else. Bot changesets can
        // always be published by any Publisher.
        'publish_by_other' => '',
        // A folder in themes/; empty for the THEME environment variable's (default bootstrap).
        'theme' => '',
        // Colours chosen for each theme in Settings, as JSON: {"bootstrap": {"accent": "#0f64a9"}}.
        // A theme declares which it offers (theme.json "colors"); App\Theme\ThemeColors.
        'theme_colors' => '',
        // Where notification emails go (only when SMTP_URL is set): contact form messages in
        // full, and the other notifications chosen for email. Never shown on the site.
        'contact_email' => '',
        // Where each notification goes: "email", "telegram", both ("email,telegram") or neither
        // (""). App\Notification\NotificationService::EVENTS. The defaults are what Imprimatur
        // did before the choice existed: everything to Telegram, contact messages by email too.
        'notify_review' => 'telegram',
        'notify_published' => 'telegram',
        'notify_message' => 'email,telegram',
        'notify_payment' => 'telegram',
        // Days a contact form message is kept before it is deleted, handled or not.
        'contact_retention_days' => '90',
        // '1': payment buttons show on the site and take payments (Admin → Payments). Off: they
        // are left out of the pages (the checks warn) and /_pay refuses; the webhook still
        // records what Stripe reports (renewals, refunds).
        'payments_enabled' => '',
        // How long a payment shows as new in the admin's menu: week, month or year
        // (App\Service\AdminBadges::PAYMENT_PERIODS).
        'payments_new_period' => 'week',
        // The Stripe webhook's last delivery: when it was accepted, and when one was refused
        // (with why). Written by the webhook, shown in Admin → Payments.
        'stripe_webhook_ok' => '',
        'stripe_webhook_refused' => '',
    ];

    /**
     * The settings visitors read, which each language can have its own text for.
     */
    public const TEXTS = ['site_name', 'site_tagline', 'footer_text'];

    /**
     * @var array<string, mixed>|null
     */
    private ?array $cache = null;

    public function get(string $name): mixed
    {
        $all = $this->all();

        return $all[$name] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->cache === null) {
            $rows = FactoryLocator::get('Table')->get('Settings')->find()
                ->where(['name IN' => array_keys(self::DEFAULTS)])
                ->all();
            $this->cache = self::DEFAULTS;
            foreach ($rows as $row) {
                $this->cache[(string)$row->get('name')] = $row->get('value');
            }
        }

        return $this->cache;
    }

    public function languages(): Languages
    {
        try {
            return Languages::parse((string)$this->get('languages'));
        } catch (InvalidArgumentException) {
            return new Languages();
        }
    }

    /**
     * All settings, with the site's texts in a language where it has them.
     *
     * @return array<string, mixed>
     */
    public function site(string $language): array
    {
        return array_filter($this->texts()[$language] ?? [], fn(string $text): bool => $text !== '') + $this->all();
    }

    /**
     * The site's texts in its other languages, by code.
     *
     * @return array<string, array<string, string>>
     */
    public function texts(): array
    {
        $texts = [];
        foreach ((array)json_decode((string)$this->get('site_texts'), true) as $code => $values) {
            $texts[(string)$code] = array_map('strval', array_intersect_key((array)$values, array_flip(self::TEXTS)));
        }

        return $texts;
    }

    public function set(string $name, mixed $value): void
    {
        if (!array_key_exists($name, self::DEFAULTS)) {
            throw new InvalidArgumentException(sprintf('Unknown setting "%s".', $name));
        }
        /** @var \Cake\ORM\Table $table */
        $table = FactoryLocator::get('Table')->get('Settings');
        $row = $table->find()->where(['name' => $name])->first() ?? $table->newEmptyEntity();
        $row->set('name', $name);
        $row->set('value', $value);
        $table->saveOrFail($row);
        $this->cache = null;
    }
}

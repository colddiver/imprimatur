<?php
declare(strict_types=1);

namespace App\Service;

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
        // '1': a person's own changeset must be published by someone else. Bot changesets can
        // always be published by any Publisher.
        'publish_by_other' => '',
        // A folder in themes/; empty for the THEME environment variable's (default bootstrap).
        'theme' => '',
        // Colours chosen for each theme in Settings, as JSON: {"bootstrap": {"accent": "#0f64a9"}}.
        // A theme declares which it offers (theme.json "colors"); App\Theme\ThemeColors.
        'theme_colors' => '',
        // Where contact form messages are emailed (only when SMTP_URL is set). Never shown on
        // the site. Empty: messages are only kept in Admin → Messages.
        'contact_email' => '',
        // Days a contact form message is kept before it is deleted, handled or not.
        'contact_retention_days' => '90',
        // '1': payment buttons show on the site and take payments (Admin → Payments). Off: they
        // are left out of the pages (the checks warn) and /_pay refuses; the webhook still
        // records what Stripe reports (renewals, refunds).
        'payments_enabled' => '',
        // The Stripe webhook's last delivery: when it was accepted, and when one was refused
        // (with why). Written by the webhook, shown in Admin → Payments.
        'stripe_webhook_ok' => '',
        'stripe_webhook_refused' => '',
    ];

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

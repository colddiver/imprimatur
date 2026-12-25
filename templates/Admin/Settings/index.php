<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, mixed> $settings
 * @var \App\Site\Languages $languages
 * @var array<string, array<string, string>> $siteTexts The site's texts in its other languages.
 * @var bool $iconCustom
 * @var string $iconVersion
 * @var array<string, \App\Theme\Theme> $themes
 * @var string $activeTheme
 * @var bool $mailEnabled
 * @var bool $telegramEnabled
 * @var bool $stripeConfigured
 * @var array<string, string> $colors The active theme's colours: chosen, or its defaults.
 * @var array<string, array{label: string, description: string, default: string, contrast: string}> $colorSpecs
 * @var array<string, list<string>> $notify The channels chosen for each notification.
 */

use App\Notification\NotificationService;
use App\Service\AdminBadges;
use App\Site\Languages;

$this->assign('title', 'Settings');
$this->assign('subtitle', 'These apply immediately, without a changeset.');
$this->start('actions');
?>
    <button class="btn btn-primary" form="settings"><i class="bi bi-check2" aria-hidden="true"></i> Save</button>
<?php $this->end(); ?>
<form method="post" enctype="multipart/form-data" id="settings">
    <input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>">
<div class="row g-4">
<div class="col-xl-6 d-flex flex-column gap-4">
<section class="card card-outline card-primary mb-0">
    <div class="card-header"><h2 class="card-title h6 mb-0"><i class="bi bi-globe2 me-1" aria-hidden="true"></i> Site</h2></div>
    <div class="card-body">
    <div class="mb-3"><label class="form-label" for="site_name">Site name</label><input class="form-control" id="site_name" name="site_name" value="<?= h((string)$settings['site_name']) ?>" required></div>
    <div class="mb-3"><label class="form-label" for="site_tagline">Tagline</label><input class="form-control" id="site_tagline" name="site_tagline" value="<?= h((string)$settings['site_tagline']) ?>"></div>
    <div class="mb-3"><label class="form-label" for="footer_text">Footer text</label><input class="form-control" id="footer_text" name="footer_text" value="<?= h((string)$settings['footer_text']) ?>" placeholder="© year and site name"></div>

    <div class="mb-3">
        <label class="form-label" for="languages">Languages</label>
        <input class="form-control" id="languages" name="languages" value="<?= h((string)$languages) ?>" aria-describedby="languages_help" autocapitalize="off" spellcheck="false">
        <div class="form-text" id="languages_help">The main one first, then any others: <code>en, fr</code>. Pages in another language live under its code (<code>/fr/</code>); to translate a page, open it in Pages.</div>
    </div>
<?php foreach ($languages->others() as $code) : ?>
    <fieldset class="mb-3 border rounded p-3">
        <legend class="form-label fs-6 float-none w-auto px-2 mb-0">In <?= h(Languages::name($code)) ?> <small class="text-body-secondary">(empty: as above)</small></legend>
<?php foreach (['site_name' => 'Site name', 'site_tagline' => 'Tagline', 'footer_text' => 'Footer text'] as $name => $label) : ?>
        <div class="mb-2"><label class="form-label" for="<?= h($name . '_' . $code) ?>"><?= h($label) ?></label><input class="form-control" id="<?= h($name . '_' . $code) ?>" name="site_texts[<?= h($code) ?>][<?= h($name) ?>]" lang="<?= h($code) ?>" value="<?= h($siteTexts[$code][$name] ?? '') ?>"></div>
<?php endforeach; ?>
    </fieldset>
<?php endforeach; ?>

    <fieldset class="mb-3">
        <legend class="form-label fs-6">Site icon</legend>
        <div class="d-flex align-items-center gap-3 mb-2">
            <img src="/icon-192.png?v=<?= h($iconVersion) ?>" width="64" height="64" alt="Current site icon" class="rounded border">
            <span class="text-body-secondary small"><?= $iconCustom ? 'Your icon.' : 'Imprimatur\'s default icon.' ?></span>
        </div>
        <input class="form-control" type="file" id="site_icon" name="site_icon" accept="image/png,image/jpeg,image/webp,image/gif" aria-describedby="site_icon_help">
        <div class="form-text" id="site_icon_help">A square PNG, at least 512 × 512 pixels, works best. Other shapes are cropped to their centre. Shown in browser tabs, bookmarks and on phone home screens.</div>
<?php if ($iconCustom) : ?>
        <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" id="site_icon_reset" name="site_icon_reset" value="1">
            <label class="form-check-label" for="site_icon_reset">Go back to Imprimatur's icon</label>
        </div>
<?php endif; ?>
    </fieldset>

    </div>
</section>

<section class="card card-outline card-primary mb-0">
    <div class="card-header"><h2 class="card-title h6 mb-0"><i class="bi bi-palette me-1" aria-hidden="true"></i> Appearance</h2></div>
    <div class="card-body">
    <fieldset class="mb-3">
        <legend class="form-label fs-6">Theme</legend>
<?php foreach ($themes as $folder => $theme) : ?>
        <div class="form-check">
            <input class="form-check-input" type="radio" name="theme" id="theme-<?= h($folder) ?>" value="<?= h($folder) ?>"<?= $folder === $activeTheme ? ' checked' : '' ?>>
            <label class="form-check-label" for="theme-<?= h($folder) ?>"><?= h($theme->title) ?> <small class="text-body-secondary"><?= h($theme->version) ?></small></label>
            <a class="small ms-2" href="/admin/theme-preview/<?= h($folder) ?>/" target="_blank" rel="noopener">Preview the site in it</a>
        </div>
<?php endforeach; ?>
        <div class="form-text">Switching rebuilds every page. Content isn't touched.</div>
    </fieldset>
<?php if ($colorSpecs) : ?>

    <fieldset class="mb-3" id="colors">
        <legend class="form-label fs-6">Colours <small class="text-body-secondary">(<?= h($themes[$activeTheme]->title) ?> theme)</small></legend>
<?php foreach ($colorSpecs as $key => $spec) : ?>
        <div class="d-flex align-items-start gap-3 mb-2">
            <input class="form-control form-control-color flex-shrink-0" type="color" id="color_<?= h($key) ?>" name="color_<?= h($key) ?>" value="<?= h($colors[$key]) ?>" aria-describedby="color_<?= h($key) ?>_help">
            <div>
                <label class="form-label mb-0" for="color_<?= h($key) ?>"><?= h($spec['label']) ?></label>
                <div class="form-text mt-0" id="color_<?= h($key) ?>_help"><?= h($spec['description']) ?></div>
<?php if ($colors[$key] !== $spec['default']) : ?>
                <div class="form-check small">
                    <input class="form-check-input" type="checkbox" id="color_<?= h($key) ?>_reset" name="color_<?= h($key) ?>_reset" value="1">
                    <label class="form-check-label" for="color_<?= h($key) ?>_reset">Back to the theme's (<?= h($spec['default']) ?>)</label>
                </div>
<?php endif; ?>
            </div>
        </div>
<?php endforeach; ?>
        <div class="form-text">Each must stay readable: at least 4.5:1 against white (white text on buttons and the header, links on the page). Dark mode adjusts them. Saving rebuilds every page.</div>
    </fieldset>
<?php endif; ?>

    </div>
</section>
</div>

<div class="col-xl-6 d-flex flex-column gap-4">
<section class="card card-outline card-primary mb-0">
    <div class="card-header"><h2 class="card-title h6 mb-0"><i class="bi bi-send me-1" aria-hidden="true"></i> Publishing</h2></div>
    <div class="card-body">
    <div class="form-check">
        <input class="form-check-input" type="checkbox" id="publish_by_other" name="publish_by_other" value="1"<?= $settings['publish_by_other'] === '1' ? ' checked' : '' ?>>
        <label class="form-check-label" for="publish_by_other">A person's own changeset must be published by someone else</label>
        <div class="form-text">Changesets from bots can always be published by any publisher.</div>
    </div>
    </div>
</section>

<section class="card card-outline card-primary mb-0" id="notifications">
    <div class="card-header"><h2 class="card-title h6 mb-0"><i class="bi bi-bell me-1" aria-hidden="true"></i> Notifications</h2></div>
    <div class="card-body">
        <div class="mb-3">
            <label class="form-label" for="contact_email">Send emails to</label>
            <input class="form-control" type="email" id="contact_email" name="contact_email" value="<?= h((string)$settings['contact_email']) ?>" aria-describedby="contact_email_help"<?= $mailEnabled ? '' : ' disabled' ?>>
            <div class="form-text" id="contact_email_help">Contact form messages come in full, with the sender as Reply-To; the others as a short notice and a link. Never shown on the site.</div>
<?php if (!$mailEnabled) : ?>
            <input type="hidden" name="contact_email" value="<?= h((string)$settings['contact_email']) ?>">
<?php endif; ?>
        </div>
        <div class="table-responsive">
        <table class="table table-sm align-middle mb-2">
            <caption class="visually-hidden">Where each notification goes</caption>
            <thead><tr><th scope="col">When</th><th scope="col" class="text-center">Email</th><th scope="col" class="text-center">Telegram</th></tr></thead>
            <tbody>
<?php foreach (NotificationService::EVENTS as $event => $label) : ?>
                <tr>
                    <th scope="row" class="fw-normal"><?= h($label) ?></th>
<?php foreach (['email' => $mailEnabled, 'telegram' => $telegramEnabled] as $channel => $on) : ?>
                    <td class="text-center"><input class="form-check-input" type="checkbox" name="notify[<?= h($event) ?>][]" value="<?= h($channel) ?>"
                        aria-label="<?= h($label . ': ' . ($channel === 'email' ? 'email' : 'Telegram')) ?>"<?= in_array($channel, $notify[$event], true) ? ' checked' : '' ?><?= $on ? '' : ' disabled' ?>></td>
<?php endforeach; ?>
                </tr>
<?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <div class="form-text mb-3">Untick both to turn a notification off. Telegram never gets who wrote or who paid: only what happened and a link.</div>
        <dl class="row small mb-0">
            <dt class="col-sm-3">Email</dt>
            <dd class="col-sm-9">
<?php if ($mailEnabled) : ?>
                On<?= trim((string)$settings['contact_email']) === '' ? ', but no address above: nothing is emailed.' : '.' ?> People can also reset their password by email.
                <button class="btn btn-sm btn-outline-secondary ms-1" formaction="/admin/settings/test-email" formnovalidate>Send me a test email</button>
<?php else : ?>
                Off: set <code>SMTP_URL</code> and <code>MAIL_FROM</code> in the app's environment. Until then, an admin resets passwords in People.
<?php endif; ?>
            </dd>
            <dt class="col-sm-3">Telegram</dt>
            <dd class="col-sm-9 mb-0">
<?php if ($telegramEnabled) : ?>
                On.
                <button class="btn btn-sm btn-outline-secondary ms-1" formaction="/admin/settings/test-telegram" formnovalidate>Send a test message</button>
<?php else : ?>
                Off: set <code>TELEGRAM_BOT_TOKEN</code> and <code>TELEGRAM_CHAT_ID</code> in the app's environment.
<?php endif; ?>
            </dd>
        </dl>
    </div>
</section>

<section class="card card-outline card-primary mb-0" id="contact">
    <div class="card-header"><h2 class="card-title h6 mb-0"><i class="bi bi-envelope me-1" aria-hidden="true"></i> Contact form</h2></div>
    <div class="card-body">
    <fieldset>
        <legend class="visually-hidden">Contact form</legend>
        <div>
            <label class="form-label" for="contact_retention_days">Keep messages for (days)</label>
            <input class="form-control" type="number" min="1" max="3650" id="contact_retention_days" name="contact_retention_days" value="<?= h((string)$settings['contact_retention_days']) ?>" style="max-width: 8rem" aria-describedby="contact_retention_help">
            <div class="form-text" id="contact_retention_help">Then they are deleted, handled or not. The form says so to the people who write.</div>
        </div>
    </fieldset>

    </div>
</section>

<section class="card card-outline card-primary mb-0" id="payments">
    <div class="card-header"><h2 class="card-title h6 mb-0"><i class="bi bi-credit-card me-1" aria-hidden="true"></i> Payments</h2></div>
    <div class="card-body">
    <fieldset>
        <legend class="visually-hidden">Payments</legend>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="payments_enabled" name="payments_enabled" value="1"<?= $settings['payments_enabled'] === '1' ? ' checked' : '' ?> aria-describedby="payments_help">
            <label class="form-check-label" for="payments_enabled">Accept payments</label>
        </div>
        <div class="form-text" id="payments_help">
            On: payment buttons (donations, tips…) show on the site and send people to Stripe. Off: the buttons are left out of the pages and nobody can pay; pages keep them, so turning this back on brings them back. Renewals and refunds of past payments are still recorded.
            <?= $stripeConfigured ? '' : 'Stripe isn\'t set up yet (<code>STRIPE_SECRET_KEY</code>): buttons can\'t be published until it is.' ?>
            <a href="/admin/payments">Prices and payments</a>.
        </div>
        <div class="mt-3">
            <label class="form-label" for="payments_new_period">Show payments as new in the menu for</label>
            <select class="form-select" id="payments_new_period" name="payments_new_period" style="max-width: 16rem" aria-describedby="payments_new_period_help">
<?php foreach (AdminBadges::PAYMENT_PERIODS as $key => $period) : ?>
                <option value="<?= h($key) ?>"<?= $settings['payments_new_period'] === $key ? ' selected' : '' ?>><?= h($period['label']) ?></option>
<?php endforeach; ?>
            </select>
            <div class="form-text" id="payments_new_period_help">Payments received in that time are counted on Payments in the menu and marked new in its list.</div>
        </div>
    </fieldset>
    </div>
</section>
</div>
</div>
<div class="mt-4"><button class="btn btn-primary"><i class="bi bi-check2" aria-hidden="true"></i> Save</button></div>
</form>

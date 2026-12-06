<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, mixed> $settings
 * @var bool $iconCustom
 * @var string $iconVersion
 * @var array<string, \App\Theme\Theme> $themes
 * @var string $activeTheme
 * @var bool $mailEnabled
 * @var bool $telegramEnabled
 * @var bool $stripeConfigured
 * @var array<string, string> $colors The active theme's colours: chosen, or its defaults.
 * @var array<string, array{label: string, description: string, default: string, contrast: string}> $colorSpecs
 */
$this->assign('title', 'Settings');
?>
<h1 class="h3 mb-3">Settings</h1>
<form method="post" enctype="multipart/form-data" class="card card-body" style="max-width: 40rem">
    <input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>">
    <div class="mb-3"><label class="form-label" for="site_name">Site name</label><input class="form-control" id="site_name" name="site_name" value="<?= h((string)$settings['site_name']) ?>" required></div>
    <div class="mb-3"><label class="form-label" for="site_tagline">Tagline</label><input class="form-control" id="site_tagline" name="site_tagline" value="<?= h((string)$settings['site_tagline']) ?>"></div>
    <div class="mb-3"><label class="form-label" for="footer_text">Footer text</label><input class="form-control" id="footer_text" name="footer_text" value="<?= h((string)$settings['footer_text']) ?>" placeholder="© year and site name"></div>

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

    <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" id="publish_by_other" name="publish_by_other" value="1"<?= $settings['publish_by_other'] === '1' ? ' checked' : '' ?>>
        <label class="form-check-label" for="publish_by_other">A person's own changeset must be published by someone else</label>
        <div class="form-text">Changesets from bots can always be published by any publisher.</div>
    </div>

    <fieldset class="mb-3">
        <legend class="form-label fs-6">Contact form</legend>
        <div class="mb-2">
            <label class="form-label" for="contact_email">Email messages to</label>
            <input class="form-control" type="email" id="contact_email" name="contact_email" value="<?= h((string)$settings['contact_email']) ?>" aria-describedby="contact_email_help"<?= $mailEnabled ? '' : ' disabled' ?>>
            <div class="form-text" id="contact_email_help"><?= $mailEnabled
                ? 'Each message is also emailed here, with the sender as Reply-To. Never shown on the site. Empty: messages are only in Messages.'
                : 'Email is off (no <code>SMTP_URL</code>): messages are only in Messages, with a Telegram notice when Telegram is set up.' ?></div>
<?php if (!$mailEnabled) : ?>
            <input type="hidden" name="contact_email" value="<?= h((string)$settings['contact_email']) ?>">
<?php endif; ?>
        </div>
        <div>
            <label class="form-label" for="contact_retention_days">Keep messages for (days)</label>
            <input class="form-control" type="number" min="1" max="3650" id="contact_retention_days" name="contact_retention_days" value="<?= h((string)$settings['contact_retention_days']) ?>" style="max-width: 8rem" aria-describedby="contact_retention_help">
            <div class="form-text" id="contact_retention_help">Then they are deleted, handled or not. The form says so to the people who write.</div>
        </div>
    </fieldset>

    <fieldset class="mb-3">
        <legend class="form-label fs-6">Payments</legend>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="payments_enabled" name="payments_enabled" value="1"<?= $settings['payments_enabled'] === '1' ? ' checked' : '' ?> aria-describedby="payments_help">
            <label class="form-check-label" for="payments_enabled">Accept payments</label>
        </div>
        <div class="form-text" id="payments_help">
            On: payment buttons (donations, tips…) show on the site and send people to Stripe. Off: the buttons are left out of the pages and nobody can pay; pages keep them, so turning this back on brings them back. Renewals and refunds of past payments are still recorded.
            <?= $stripeConfigured ? '' : 'Stripe isn\'t set up yet (<code>STRIPE_SECRET_KEY</code>): buttons can\'t be published until it is.' ?>
            <a href="/admin/payments">Prices and payments</a>.
        </div>
    </fieldset>

    <div class="form-text mb-3">These apply immediately, without a changeset.</div>
    <button class="btn btn-primary">Save</button>
</form>

<section class="card card-body mt-4" style="max-width: 40rem">
    <h2 class="h5">Email and notifications</h2>
    <p class="text-body-secondary small">Set in the app's environment (see the deployment files in deploy/ and compose.prod.yaml), not here.</p>
    <dl class="row mb-0">
        <dt class="col-sm-4">Email</dt>
        <dd class="col-sm-8">
<?php if ($mailEnabled) : ?>
            On: people can reset their password by email.
            <form method="post" action="/admin/settings/test-email" class="mt-1"><input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>"><button class="btn btn-sm btn-outline-secondary">Send me a test email</button></form>
<?php else : ?>
            Off: set <code>SMTP_URL</code> and <code>MAIL_FROM</code>. Until then, an admin resets passwords in People.
<?php endif; ?>
        </dd>
        <dt class="col-sm-4">Telegram</dt>
        <dd class="col-sm-8">
<?php if ($telegramEnabled) : ?>
            On: a message when a changeset is ready for review, when one is published, and when the contact form receives a message (its kind and a link only).
            <form method="post" action="/admin/settings/test-telegram" class="mt-1"><input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>"><button class="btn btn-sm btn-outline-secondary">Send a test message</button></form>
<?php else : ?>
            Off: set <code>TELEGRAM_BOT_TOKEN</code> and <code>TELEGRAM_CHAT_ID</code>.
<?php endif; ?>
        </dd>
    </dl>
</section>
<p class="mt-3"><a href="/admin/system">System information</a>: versions, database, storage and packages.</p>

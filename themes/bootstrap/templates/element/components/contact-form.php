<?php
/**
 * The contact form. Field names, limits and the post address come from the app
 * ($contactForm, App\Contact\ContactFormView); this template only decides the markup.
 *
 * Works without JavaScript (the server checks every field and shows errors), except the spam
 * check: a proof of work the browser solves (the ALTCHA widget), which needs JavaScript.
 *
 * @var \App\View\AppView $this
 * @var string|null $label The send button's text.
 * @var array<string, mixed> $attributes privacy (URL of the privacy policy), subject
 * @var array<string, mixed> $contactForm
 */
$form = $contactForm;
$values = $form['values'];
$errors = $form['errors'];
$privacy = $attributes['privacy'] ?? null;
$subject = (string)($values['subject'] ?? '') !== '' ? (string)$values['subject'] : (string)($attributes['subject'] ?? 'general');
$value = fn(string $field): string => (string)($values[$field] ?? '');
// Class and ARIA attributes of a field: marked invalid and described by its error and help.
$attrs = function (string $field, string $class, ?string $help = null) use ($errors): string {
    $describedBy = array_filter([$help, isset($errors[$field]) ? "contact-$field-error" : null]);

    return 'class="' . $class . (isset($errors[$field]) ? ' is-invalid" aria-invalid="true' : '') . '"'
        . ($describedBy ? ' aria-describedby="' . implode(' ', $describedBy) . '"' : '');
};
$error = fn(string $field): string => isset($errors[$field])
    ? '<div class="invalid-feedback" id="contact-' . $field . '-error">' . h($errors[$field]) . '</div>'
    : '';
$fieldNames = [
    'name' => __d('bootstrap_theme', 'Name'),
    'email' => __d('bootstrap_theme', 'Email'),
    'subject' => __d('bootstrap_theme', 'Subject'),
    'message' => __d('bootstrap_theme', 'Message'),
];
?>
<section class="contact-form my-4" aria-labelledby="contact-heading">
<?php if ($form['status'] === 'sent') : ?>
    <div class="alert alert-success" role="status" id="contact-heading">
        <p class="fw-semibold mb-1"><?= h(__d('bootstrap_theme', 'Thank you, your message was sent.')) ?></p>
        <p class="mb-0"><?= h(__d('bootstrap_theme', 'If it needs an answer, we\'ll reply by email.')) ?></p>
    </div>
<?php else : ?>
    <h2 class="visually-hidden" id="contact-heading"><?= h(__d('bootstrap_theme', 'Contact form')) ?></h2>
<?php if ($form['disabled']) : ?>
    <p class="alert alert-secondary"><?= h(__d('bootstrap_theme', 'Preview: this form can\'t be sent from here.')) ?></p>
<?php endif; ?>
<?php if ($form['notice']) : ?>
    <div class="alert alert-danger" role="alert">
        <p class="mb-0"><?= h((string)$form['notice']) ?></p>
<?php if ($errors) : ?>
        <ul class="mb-0 mt-2">
<?php foreach ($errors as $field => $message) : ?>
            <li><?= __d('bootstrap_theme', '{0}: {1}', '<a class="alert-link" href="#contact-' . h((string)$field) . '">' . h($fieldNames[$field] ?? (string)$field) . '</a>', h((string)$message)) ?></li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
    </div>
<?php endif; ?>
    <noscript>
        <p class="alert alert-warning"><?= h(__d('bootstrap_theme', 'To send this form, turn on JavaScript for this site. It runs a spam check in your browser: no cookies, and nothing is sent anywhere else. You can fill in the form now and send it once JavaScript is on.')) ?></p>
    </noscript>
    <form method="post" action="<?= h((string)$form['action']) ?>" class="contact-form-fields">
        <fieldset<?= $form['disabled'] ? ' disabled' : '' ?>>
            <legend class="visually-hidden"><?= h(__d('bootstrap_theme', 'Your message')) ?></legend>
            <input type="hidden" name="page" value="<?= (int)$form['pageId'] ?>">
            <div class="mb-3">
                <label class="form-label" for="contact-name"><?= h($fieldNames['name']) ?> <span class="text-body-secondary"><?= h(__d('bootstrap_theme', '(optional)')) ?></span></label>
                <input <?= $attrs('name', 'form-control') ?> type="text" id="contact-name" name="name" autocomplete="name" maxlength="<?= (int)$form['limits']['name'] ?>" value="<?= h($value('name')) ?>">
                <?= $error('name') ?>
            </div>
            <div class="mb-3">
                <label class="form-label" for="contact-email"><?= h($fieldNames['email']) ?></label>
                <input <?= $attrs('email', 'form-control') ?> type="email" id="contact-email" name="email" autocomplete="email" required maxlength="<?= (int)$form['limits']['email'] ?>" value="<?= h($value('email')) ?>">
                <?= $error('email') ?>
            </div>
            <div class="mb-3">
                <label class="form-label" for="contact-subject"><?= h($fieldNames['subject']) ?></label>
                <select <?= $attrs('subject', 'form-select') ?> id="contact-subject" name="subject" required>
<?php foreach ($form['subjects'] as $key => $text) : ?>
                    <option value="<?= h((string)$key) ?>"<?= $key === $subject ? ' selected' : '' ?>><?= h((string)$text) ?></option>
<?php endforeach; ?>
                </select>
                <?= $error('subject') ?>
            </div>
            <div class="mb-3">
                <label class="form-label" for="contact-message"><?= h($fieldNames['message']) ?></label>
                <textarea <?= $attrs('message', 'form-control', 'contact-message-help') ?> id="contact-message" name="message" rows="7" required minlength="<?= (int)$form['limits']['messageMin'] ?>" maxlength="<?= (int)$form['limits']['messageMax'] ?>"><?= h($value('message')) ?></textarea>
                <div class="form-text" id="contact-message-help"><?= h(__d('bootstrap_theme', 'Up to {0} characters.', $this->Number->format((int)$form['limits']['messageMax']))) ?></div>
                <?= $error('message') ?>
            </div>
            <div class="contact-form-hp" aria-hidden="true">
                <label for="contact-<?= h((string)$form['honeypot']) ?>"><?= h(__d('bootstrap_theme', 'Leave this field empty')) ?></label>
                <input type="text" id="contact-<?= h((string)$form['honeypot']) ?>" name="<?= h((string)$form['honeypot']) ?>" tabindex="-1" autocomplete="off" value="">
            </div>
            <p class="form-text">
                <?= h(__d('bootstrap_theme', 'We use what you send only to answer you, and delete it after {0} days.', (int)$form['retentionDays'])) ?><?php if ($privacy) : ?>
                <?= __d('bootstrap_theme', 'See our {0}privacy policy{1}.', '<a href="' . h((string)$privacy) . '">', '</a>') ?><?php endif; ?>
            </p>
            <div class="mb-3">
                <altcha-widget challenge="<?= h((string)$form['challengeUrl']) ?>" name="altcha" auto="onfocus" configuration="<?= h((string)json_encode(['humanInteractionSignature' => false, 'hideFooter' => true])) ?>"></altcha-widget>
            </div>
            <button type="submit" class="btn btn-primary"><?= h($label ?: __d('bootstrap_theme', 'Send')) ?></button>
        </fieldset>
    </form>
<?php if (!$form['disabled']) : ?>
    <script src="<?= h((string)$form['scriptUrl']) ?>" defer></script>
<?php endif; ?>
<?php endif; ?>
</section>

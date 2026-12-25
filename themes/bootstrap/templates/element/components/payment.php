<?php
/**
 * A payment button (a donation, a tip… as its `for` says). It posts the page and the price's key to the app, which sends the visitor to
 * Stripe's payment page; the amount comes from Admin → Payments ($attributes['price']), never
 * from the page. A plain form: no JavaScript, and nothing here differs between visitors, so
 * the page can be cached.
 *
 * @var \App\View\AppView $this
 * @var string|null $label The button's text.
 * @var array<string, mixed> $attributes price: key, available, product, amount (text), currency, custom_amount,
 *   interval (available is false while payments are turned off in Settings: no button then);
 *   for: what the payment is for, as the page says ("donation", "tip"), or absent.
 * @var array<string, mixed> $paymentForm pageId, action, disabled, key, status (thanks, failed), notice
 */
$price = $attributes['price'] ?? null;
if (!is_array($price)) {
    return;
}
$form = $paymentForm;
$mine = $form['key'] === $price['key'];
if (!$price['available']) {
    if ($mine && $form['status'] === 'failed' && $form['notice']) {
        echo '<div class="alert alert-warning my-4" role="alert">' . h((string)$form['notice']) . '</div>';
    }

    return;
}
$for = trim((string)($attributes['for'] ?? ''));
$text = trim((string)$label) !== '' ? (string)$label : __d('bootstrap_theme', 'Pay');
$detail = $price['custom_amount'] ? __d('bootstrap_theme', 'You choose the amount') : (string)$price['amount'];
?>
<div class="payment my-4">
<?php if ($mine && $form['status'] === 'thanks') : ?>
    <div class="alert alert-success" role="status">
        <p class="fw-semibold mb-1"><?= h($for !== '' ? __d('bootstrap_theme', 'Thank you for your {0}!', $for) : __d('bootstrap_theme', 'Thank you, your payment went through.')) ?></p>
        <p class="mb-0"><?= h(__d('bootstrap_theme', 'Stripe emails you a receipt.')) ?><?= $price['interval'] ? ' ' . h(__d('bootstrap_theme', 'You can stop it at any time from the link in that email.')) : '' ?></p>
    </div>
<?php else : ?>
<?php if ($mine && $form['status'] === 'failed' && $form['notice']) : ?>
    <div class="alert alert-danger" role="alert"><?= h((string)$form['notice']) ?></div>
<?php endif; ?>
    <form method="post" action="<?= h($form['action']) ?>" class="d-flex flex-wrap align-items-center gap-3">
        <input type="hidden" name="page" value="<?= (int)$form['pageId'] ?>">
        <input type="hidden" name="price" value="<?= h((string)$price['key']) ?>">
        <button type="submit" class="btn btn-lg btn-primary"<?= $form['disabled'] ? ' disabled' : '' ?>><?= h($text) ?></button>
        <span class="small text-body-secondary"><?= h($detail) ?> · <?= h(__d('bootstrap_theme', 'secure payment by Stripe')) ?><?= $form['disabled'] ? ' · ' . h(__d('bootstrap_theme', 'not in a preview')) : '' ?></span>
    </form>
<?php endif; ?>
</div>

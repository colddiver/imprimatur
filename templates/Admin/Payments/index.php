<?php
/**
 * @var \App\View\AppView $this
 * @var bool $configured
 * @var bool $livemode
 * @var bool $webhookSecretSet
 * @var string $webhookUrl
 * @var string $webhookOk
 * @var string $webhookRefused
 * @var list<string> $events
 * @var array<string, \App\Payment\PriceView> $prices
 * @var array<string, list<string>> $usedOn
 * @var list<\Cake\Datasource\EntityInterface> $payments
 * @var array<string, int> $totals Net paid amounts by currency, over the payments listed.
 * @var array<int, string> $pagePaths
 * @var bool $paymentsEnabled On in Settings (set for every admin page).
 * @var \Cake\I18n\DateTime $newSince Payments received since then are flagged as new.
 * @var string $newPeriod The period that makes them new, in words.
 */

use App\Payment\Money;
use App\Service\AdminBadges;

$this->assign('title', 'Payments');
$csrf = h($this->getRequest()->getAttribute('csrfToken'));
$statusBadge = [
    'paid' => 'text-bg-success',
    'pending' => 'text-bg-warning',
    'failed' => 'text-bg-danger',
    'refunded' => 'text-bg-secondary',
    'partly_refunded' => 'text-bg-secondary',
];
$dashboard = fn(bool $live): string => 'https://dashboard.stripe.com/' . ($live ? '' : 'test/');
?>
<?php if (!$paymentsEnabled) : ?>
<div class="callout callout-warning">Payments are <strong>off</strong>: payment buttons aren't shown on the site. Turn them on in <a href="/admin/settings">Settings</a>.</div>
<?php endif; ?>
<?php $this->assign('subtitle', 'Payment buttons (donations, tips…) send people to Stripe\'s own payment page; card details never reach this server. Who paid stays in Stripe: here you see amounts, and a link to each payment in Stripe.'); ?>

<section class="card mb-4">
    <div class="card-header"><h2 class="card-title h6 mb-0"><i class="bi bi-stripe" aria-hidden="true"></i> Stripe</h2></div>
    <dl class="card-body row mb-0">
        <dt class="col-sm-3">Secret key</dt>
        <dd class="col-sm-9">
<?php if ($configured) : ?>
            Set, <?= $livemode ? '<span class="badge text-bg-success">live</span>: real payments.' : '<span class="badge text-bg-warning">test</span>: no real money moves (cards like 4242 4242 4242 4242).' ?>
<?php else : ?>
            Not set: payment buttons can't be published. Set <code>STRIPE_SECRET_KEY</code> (a restricted key allowed to read Products and Prices and write Checkout Sessions is enough).
<?php endif; ?>
        </dd>
        <dt class="col-sm-3">Webhook</dt>
        <dd class="col-sm-9">
<?php if ($webhookSecretSet) : ?>
            Signing secret set.
<?php else : ?>
            <span class="text-danger">Signing secret not set:</span> payments won't show up here. Set <code>STRIPE_WEBHOOK_SECRET</code>.
<?php endif; ?>
            In Stripe (Developers → Webhooks), the endpoint is <code><?= h($webhookUrl) ?></code>, sending
            <?= implode(', ', array_map(fn(string $e): string => '<code>' . h($e) . '</code>', $events)) ?>.
            <div class="small mt-1">
                Last event accepted: <?= $webhookOk !== '' ? h($webhookOk) : 'none yet' ?>.
<?php if ($webhookRefused !== '') : ?>
                <br><span class="text-danger">Last refused: <?= h($webhookRefused) ?></span>
<?php endif; ?>
            </div>
        </dd>
    </dl>
</section>

<section class="card mb-4">
    <div class="card-header d-flex align-items-center">
        <h2 class="card-title h6 mb-0">Prices the site may charge</h2>
<?php if ($configured && $prices) : ?>
        <form method="post" action="/admin/payments/refresh" class="ms-auto">
            <input type="hidden" name="_csrfToken" value="<?= $csrf ?>">
            <button class="btn btn-sm btn-outline-secondary">Read again from Stripe</button>
        </form>
<?php endif; ?>
    </div>
    <div class="card-body">
        <p class="small text-body-secondary">A page uses a price by its key: <code>::payment[Leave a tip]{price="bikemeter-tip" for="tip"}</code>, where <code>for</code> says what the payment is for. Agents can use these keys but can't add or change them. Amounts are set in Stripe, on the price; Stripe can't change a price's amount, so for a new amount (or to go from test to live) create the price in Stripe and use <em>Change price</em>: pages keep their key.</p>
<?php if ($prices) : ?>
        <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Key</th><th>Product</th><th>Amount</th><th>Used on</th><th></th></tr></thead>
            <tbody>
<?php foreach ($prices as $key => $price) : ?>
                <tr>
                    <td><code><?= h($key) ?></code></td>
                    <td><?= h($price->productName) ?>
                        <?= !$price->active ? '<span class="badge text-bg-danger">inactive in Stripe</span>' : '' ?>
                        <?= $price->livemode !== $livemode ? '<span class="badge text-bg-warning">' . ($price->livemode ? 'live' : 'test') . ' price</span>' : '' ?></td>
                    <td><?= h($price->amountText()) ?></td>
                    <td class="small"><?= $usedOn[$key] ? h(implode(', ', $usedOn[$key])) : '<span class="text-body-secondary">no live page</span>' ?></td>
                    <td class="text-end text-nowrap">
                        <details class="d-inline-block text-start">
                            <summary class="btn btn-sm btn-link p-0">Change price</summary>
                            <form method="post" action="/admin/payments/replace" class="d-flex gap-1 mt-1">
                                <input type="hidden" name="_csrfToken" value="<?= $csrf ?>">
                                <input type="hidden" name="key" value="<?= h($key) ?>">
                                <input class="form-control form-control-sm font-monospace" name="stripe_price_id" required pattern="price_[A-Za-z0-9]+" placeholder="price_…" aria-label="New Stripe price ID for <?= h($key) ?>">
                                <button class="btn btn-sm btn-outline-primary">Use</button>
                            </form>
                        </details>
<?php if (!$usedOn[$key]) : ?>
                        <form method="post" action="/admin/payments/remove" onsubmit="return confirm('Remove <?= h($key) ?>? Pages won\'t be able to use it.')">
                            <input type="hidden" name="_csrfToken" value="<?= $csrf ?>">
                            <input type="hidden" name="key" value="<?= h($key) ?>">
                            <button class="btn btn-sm btn-link text-danger p-0">Remove</button>
                        </form>
<?php endif; ?>
                    </td>
                </tr>
<?php endforeach; ?>
            </tbody>
        </table>
        </div>
<?php endif; ?>
<?php if ($configured) : ?>
        <form method="post" action="/admin/payments/add" class="row g-2 align-items-end">
            <input type="hidden" name="_csrfToken" value="<?= $csrf ?>">
            <div class="col-md-4"><label class="form-label" for="key">Key</label><input class="form-control font-monospace" id="key" name="key" required pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="60" placeholder="bikemeter-tip"></div>
            <div class="col-md-5"><label class="form-label" for="stripe_price_id">Stripe price ID</label><input class="form-control font-monospace" id="stripe_price_id" name="stripe_price_id" required pattern="price_[A-Za-z0-9]+" placeholder="price_1Pq…"></div>
            <div class="col-md-3"><button class="btn btn-primary w-100">Add</button></div>
            <div class="form-text">In Stripe: Product catalog → a product → a price → copy its ID. A one-time price (fixed, or "customer chooses what to pay") or a recurring one (monthly support).</div>
        </form>
<?php endif; ?>
    </div>
</section>

<?php
$newCount = count(array_filter($payments, fn($p): bool => in_array($p->get('status'), AdminBadges::RECEIVED, true) && $p->get('created') >= $newSince));
?>
<section class="card card-outline card-success">
    <div class="card-header d-flex align-items-center gap-2">
        <h2 class="card-title h6 mb-0">Received</h2>
<?php if ($newCount) : ?>
        <span class="badge rounded-pill text-bg-success"><?= $newCount ?> new</span>
<?php endif; ?>
        <span class="ms-auto small text-body-secondary">New: received in <?= h($newPeriod) ?> (<a href="/admin/settings#payments">Settings</a>)</span>
    </div>
    <div class="card-body">
<?php if (!$payments) : ?>
        <p class="text-body-secondary mb-0">No payments yet.</p>
<?php else : ?>
        <p class="small">Net of refunds, over the list below: <?= h(implode(', ', array_map(fn(string $c, int $a): string => Money::format($a, $c), array_keys($totals), $totals)) ?: 'nothing') ?>. Stripe's fees aren't counted.</p>
        <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>When</th><th>For</th><th>Amount</th><th>Price</th><th>Page</th><th>Status</th><th></th></tr></thead>
            <tbody>
<?php foreach ($payments as $payment) :
    $live = (bool)$payment->get('livemode');
    $pi = $payment->get('payment_intent_id');
    $sub = $payment->get('subscription_id');
    $link = $pi ? $dashboard($live) . 'payments/' . $pi : ($sub ? $dashboard($live) . 'subscriptions/' . $sub : null);
    $status = (string)$payment->get('status');
    ?>
                <tr>
                    <td class="small text-nowrap"><?= h($payment->get('created')?->format('Y-m-d H:i')) ?><?= in_array($status, AdminBadges::RECEIVED, true) && $payment->get('created') >= $newSince ? ' <span class="badge rounded-pill text-bg-success">new</span>' : '' ?></td>
                    <td><?= h((string)$payment->get('purpose')) ?></td>
                    <td><?= h(Money::format((int)$payment->get('amount'), (string)$payment->get('currency'))) ?>
                        <?= (int)$payment->get('amount_refunded') > 0 ? '<span class="small text-body-secondary">(' . h(Money::format((int)$payment->get('amount_refunded'), (string)$payment->get('currency'))) . ' refunded)</span>' : '' ?></td>
                    <td><code><?= h((string)$payment->get('price_key')) ?></code><?= $payment->get('kind') === 'renewal' ? ' <span class="badge text-bg-light">renewal</span>' : '' ?></td>
                    <td class="small"><?= h($pagePaths[(int)$payment->get('page_id')] ?? '') ?></td>
                    <td><span class="badge <?= $statusBadge[$status] ?? 'text-bg-secondary' ?>"><?= h(str_replace('_', ' ', $status)) ?></span><?= $live ? '' : ' <span class="badge text-bg-warning">test</span>' ?></td>
                    <td class="text-end"><?= $link ? '<a href="' . h($link) . '" target="_blank" rel="noopener">In Stripe</a>' : '' ?></td>
                </tr>
<?php endforeach; ?>
            </tbody>
        </table>
        </div>
<?php endif; ?>
    </div>
</section>

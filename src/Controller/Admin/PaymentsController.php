<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Payment\PaymentException;
use App\Payment\PriceCatalog;
use App\Payment\StripeClient;
use App\Service\AdminBadges;
use App\Service\PageCacheService;
use App\Service\SettingsService;
use App\Site\SiteStateFactory;
use Cake\Core\Configure;
use Cake\Http\Response;

/**
 * Payments (Admins): whether Stripe is set up, the prices the site may charge, and the payments
 * Stripe reported. Adding a price reads it from Stripe; a key can be pointed at another Stripe
 * price (a new amount, or going live); removing one is refused while a live page has a button
 * for it.
 */
class PaymentsController extends AdminController
{
    /**
     * Webhook events Imprimatur handles; the endpoint in Stripe should send these.
     */
    public const EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.async_payment_failed',
        'invoice.paid',
        'charge.refunded',
    ];

    public function index(): void
    {
        $stripe = StripeClient::fromConfig();
        $catalog = new PriceCatalog();
        $prices = $catalog->all();
        $usedOn = [];
        foreach (array_keys($prices) as $key) {
            $usedOn[$key] = $catalog->livePagesUsing($key);
        }
        $payments = $this->fetchTable('Payments')->find()->orderBy(['id' => 'DESC'])->limit(200)->all()->toList();
        $totals = [];
        foreach ($payments as $payment) {
            if (in_array($payment->get('status'), ['paid', 'partly_refunded'], true)) {
                $currency = (string)$payment->get('currency');
                $totals[$currency] = ($totals[$currency] ?? 0) + (int)$payment->get('amount') - (int)$payment->get('amount_refunded');
            }
        }
        $settings = new SettingsService();
        $badges = new AdminBadges($settings);
        $state = (new SiteStateFactory())->published();
        $pagePaths = [];
        foreach ($state->visibleNodes() as $node) {
            $pagePaths[$node->id] = (string)$state->path($node->id);
        }

        $this->set([
            'configured' => $stripe !== null,
            'livemode' => $stripe?->livemode() ?? false,
            'webhookSecretSet' => (string)Configure::read('Imprimatur.stripe.webhookSecret', '') !== '',
            'webhookUrl' => rtrim((string)Configure::read('Imprimatur.siteUrl'), '/') . '/_stripe/webhook',
            'webhookOk' => (string)$settings->get('stripe_webhook_ok'),
            'webhookRefused' => (string)$settings->get('stripe_webhook_refused'),
            'events' => self::EVENTS,
            'prices' => $prices,
            'usedOn' => $usedOn,
            'payments' => $payments,
            'totals' => $totals,
            'pagePaths' => $pagePaths,
            'newSince' => $badges->paymentsSince(),
            'newPeriod' => AdminBadges::PAYMENT_PERIODS[$badges->paymentPeriod()]['label'],
        ]);
    }

    public function add(): ?Response
    {
        $this->request->allowMethod('post');
        $stripe = StripeClient::fromConfig();
        if ($stripe === null) {
            $this->Flash->error('Set STRIPE_SECRET_KEY first.');

            return $this->redirect('/admin/payments');
        }
        $key = (string)$this->request->getData('key');
        try {
            $price = (new PriceCatalog())->add($key, (string)$this->request->getData('stripe_price_id'), $stripe);
            $this->audit('payments.price_add', null, ['key' => $price->key, 'amount' => $price->amountText()]);
            $this->Flash->success(sprintf(
                '"%s" added: %s, %s. Pages can use ::payment[…]{price="%s"}.',
                $price->key,
                $price->productName,
                $price->amountText(),
                $price->key,
            ));
        } catch (PaymentException $e) {
            $this->Flash->error($e->getMessage());
        }

        return $this->redirect('/admin/payments');
    }

    public function refresh(): ?Response
    {
        $this->request->allowMethod('post');
        $stripe = StripeClient::fromConfig();
        if ($stripe === null) {
            $this->Flash->error('Set STRIPE_SECRET_KEY first.');

            return $this->redirect('/admin/payments');
        }
        $problems = (new PriceCatalog())->refresh($stripe);
        $this->audit('payments.price_refresh');
        if ($problems === []) {
            $this->Flash->success('Prices read again from Stripe.');
        } else {
            $this->Flash->warning('Some prices couldn\'t be read from Stripe: ' . implode(' ', $problems));
        }
        // Amounts on pages come from these prices: rebuild the page cache.
        (new PageCacheService())->rebuild((new SiteStateFactory())->published());

        return $this->redirect('/admin/payments');
    }

    public function replace(): ?Response
    {
        $this->request->allowMethod('post');
        $stripe = StripeClient::fromConfig();
        if ($stripe === null) {
            $this->Flash->error('Set STRIPE_SECRET_KEY first.');

            return $this->redirect('/admin/payments');
        }
        $key = (string)$this->request->getData('key');
        try {
            $price = (new PriceCatalog())->replace($key, (string)$this->request->getData('stripe_price_id'), $stripe);
            $this->audit('payments.price_replace', null, ['key' => $key, 'amount' => $price->amountText()]);
            $this->Flash->success(sprintf('"%s" now charges %s (%s).', $key, $price->amountText(), $price->productName));
            // The amount next to the buttons changed: rebuild the page cache.
            (new PageCacheService())->rebuild((new SiteStateFactory())->published());
        } catch (PaymentException $e) {
            $this->Flash->error($e->getMessage());
        }

        return $this->redirect('/admin/payments');
    }

    public function remove(): ?Response
    {
        $this->request->allowMethod('post');
        $key = (string)$this->request->getData('key');
        try {
            (new PriceCatalog())->remove($key);
            $this->audit('payments.price_remove', null, ['key' => $key]);
            $this->Flash->success(sprintf('"%s" removed. No page can use it any more.', $key));
        } catch (PaymentException $e) {
            $this->Flash->error($e->getMessage());
        }

        return $this->redirect('/admin/payments');
    }
}

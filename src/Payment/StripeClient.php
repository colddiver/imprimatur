<?php
declare(strict_types=1);

namespace App\Payment;

use Cake\Core\Configure;
use Cake\Http\Client;
use Throwable;

/**
 * The three Stripe API calls Imprimatur makes: read a price (with its product), create a
 * Checkout Session, and nothing else. Card details never reach this server: people pay on
 * Stripe's own page. The secret key never appears in an error or a log.
 */
final class StripeClient
{
    private const API = 'https://api.stripe.com/v1/';

    public function __construct(
        private readonly string $secretKey,
        private readonly Client $http = new Client(['timeout' => 10]),
    ) {
    }

    /**
     * The configured client, or null while STRIPE_SECRET_KEY is unset.
     */
    public static function fromConfig(): ?self
    {
        $key = (string)Configure::read('Imprimatur.stripe.secretKey', '');

        return $key === '' ? null : new self($key);
    }

    /**
     * True for a live key, false for a test (sandbox) key.
     */
    public function livemode(): bool
    {
        return !str_contains($this->secretKey, '_test_');
    }

    /**
     * A price and its product.
     *
     * @return array<string, mixed>
     * @throws \App\Payment\PaymentException
     */
    public function price(string $priceId): array
    {
        if (!preg_match('/^price_[A-Za-z0-9]+$/', $priceId)) {
            throw new PaymentException('A Stripe price ID looks like price_1Pq…: copy it from the price in Stripe\'s dashboard.');
        }

        return $this->call('get', 'prices/' . $priceId, ['expand' => ['product']]);
    }

    /**
     * Creates a Checkout Session.
     *
     * @param array<string, mixed> $params As Stripe documents them; nested arrays are encoded
     *   as Stripe expects (line_items[0][price]=…).
     * @return array<string, mixed>
     * @throws \App\Payment\PaymentException
     */
    public function createCheckoutSession(array $params): array
    {
        return $this->call('post', 'checkout/sessions', $params);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $params): array
    {
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $headers = ['Authorization' => 'Bearer ' . $this->secretKey];
        try {
            $response = $method === 'get'
                ? $this->http->get(self::API . $path . ($query === '' ? '' : '?' . $query), [], ['headers' => $headers])
                : $this->http->post(self::API . $path, $query, [
                    'headers' => $headers + ['Content-Type' => 'application/x-www-form-urlencoded'],
                ]);
        } catch (Throwable $e) {
            throw new PaymentException('Stripe can\'t be reached: ' . str_replace($this->secretKey, '…', $e->getMessage()));
        }
        $body = $response->getJson();
        if (!$response->isOk() || !is_array($body)) {
            $message = is_array($body) ? (string)($body['error']['message'] ?? '') : '';
            throw new PaymentException(sprintf(
                'Stripe refused the request (%d%s).',
                $response->getStatusCode(),
                $message !== '' ? ': ' . str_replace($this->secretKey, '…', $message) : '',
            ));
        }

        return $body;
    }
}

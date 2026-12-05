<?php
declare(strict_types=1);

namespace App\Contact;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\VerifySolutionOptions;
use App\Core\Secrets;
use Cake\Core\Configure;
use Cake\Database\Exception\QueryException;
use Cake\Datasource\FactoryLocator;
use Cake\I18n\DateTime;
use Throwable;

/**
 * Keeps bots out of the contact form, without a third party and without cookies:
 *
 * - ALTCHA proof of work: the browser fetches a signed challenge (GET /_contact/challenge) and
 *   spends a second or two of CPU solving it. Each solution is accepted once, until it expires.
 *   A page on another site can't read the challenge (no CORS), so it is also the form's
 *   anti-forgery token.
 * - The challenge carries the time it was issued (signed): a form sent less than a few seconds
 *   later was not filled in by a person.
 * - A honeypot field people never see or fill in.
 * - A rate limit per sender address. Only a keyed hash of the address is stored (IPv6 cut to
 *   its /64), and only for the length of the window.
 *
 * Limits come from Imprimatur.contact (config/imprimatur.php).
 */
class SpamGuard
{
    public const HONEYPOT = 'website';

    private const DEFAULTS = [
        'powCost' => 5000,
        'powCounterMin' => 5000,
        'powCounterMax' => 10000,
        'challengeTtl' => 3600,
        'minFillSeconds' => 3,
        'rateLimit' => 5,
        'rateWindow' => 3600,
    ];

    private string $secret;

    /**
     * @var array{powCost: int, powCounterMin: int, powCounterMax: int, challengeTtl: int, minFillSeconds: int, rateLimit: int, rateWindow: int}
     */
    private array $config;

    /**
     * @param string|null $secret Key for the challenge signatures and address hashes; DATA/secrets/contact_secret by default.
     * @param array<string, int>|null $config Overrides Imprimatur.contact.
     */
    public function __construct(?string $secret = null, ?array $config = null)
    {
        $this->secret = $secret ?? Secrets::get('contact_secret');
        $config ??= (array)Configure::read('Imprimatur.contact', []);
        $merged = self::DEFAULTS;
        foreach (self::DEFAULTS as $key => $default) {
            if (isset($config[$key]) && is_numeric($config[$key])) {
                $merged[$key] = max(0, (int)$config[$key]);
            }
        }
        $this->config = $merged;
    }

    /**
     * @return array{powCost: int, powCounterMin: int, powCounterMax: int, challengeTtl: int, minFillSeconds: int, rateLimit: int, rateWindow: int}
     */
    public function config(): array
    {
        return $this->config;
    }

    /**
     * A new signed challenge, as the ALTCHA widget expects it.
     *
     * @return array<string, mixed>
     */
    public function challenge(?int $now = null): array
    {
        $now ??= time();

        return $this->altcha()->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2(),
            cost: max(1, $this->config['powCost']),
            counter: random_int(
                $this->config['powCounterMin'],
                max($this->config['powCounterMin'], $this->config['powCounterMax']),
            ),
            data: ['t' => $now],
            expiresAt: $now + max(60, $this->config['challengeTtl']),
        ))->toArray();
    }

    /**
     * Checks the proof of work posted with the form and spends it.
     *
     * @param string $payload The widget's field (base64 JSON).
     * @return \App\Contact\GuardFailure|null Null when it passes.
     */
    public function verify(string $payload, ?int $now = null): ?GuardFailure
    {
        $now ??= time();
        $payload = trim($payload);
        if ($payload === '') {
            return GuardFailure::Missing;
        }
        if (strlen($payload) > 4096) {
            return GuardFailure::Invalid;
        }
        try {
            $parsed = Payload::fromBase64($payload);
            $result = $this->altcha()->verifySolution(new VerifySolutionOptions(
                algorithm: new Pbkdf2(),
                payload: $parsed,
            ));
        } catch (Throwable) {
            return GuardFailure::Invalid;
        }
        if ($result->expired) {
            return GuardFailure::Expired;
        }
        if (!$result->verified) {
            return GuardFailure::Invalid;
        }

        $params = $parsed->challenge->parameters;
        $issued = $params->data['t'] ?? null;
        if (!is_int($issued)) {
            return GuardFailure::Invalid;
        }
        if ($now - $issued < $this->config['minFillSeconds']) {
            return GuardFailure::TooFast;
        }

        // Spend it: the unique index makes a second use fail, even when two arrive at once.
        $table = FactoryLocator::get('Table')->get('ContactSpentChallenges');
        $row = $table->newEntity([
            'hash' => hash('sha256', (string)$parsed->challenge->signature),
            'expires' => DateTime::createFromTimestamp((int)ceil((float)($params->expiresAt ?? $now + 3600))),
        ]);
        try {
            if (!$table->save($row)) {
                return GuardFailure::Replayed;
            }
        } catch (QueryException) {
            return GuardFailure::Replayed;
        }

        return null;
    }

    /**
     * Whether the honeypot field was filled in (only bots do that).
     *
     * @param array<string, mixed> $data The posted form.
     */
    public function honeypotTripped(array $data): bool
    {
        $value = $data[self::HONEYPOT] ?? '';

        return !is_string($value) || trim($value) !== '';
    }

    /**
     * The stored form of a client address: a keyed hash of the IPv4 address, or of the IPv6 /64
     * (one home or phone gets a whole /64). Can't be turned back into the address without the key.
     */
    public function clientKey(string $ip): string
    {
        $packed = filter_var($ip, FILTER_VALIDATE_IP) === false ? false : inet_pton($ip);
        if ($packed !== false && strlen($packed) === 16) {
            $packed = substr($packed, 0, 8);
        }

        return hash_hmac('sha256', 'client|' . ($packed === false ? $ip : $packed), $this->secret);
    }

    /**
     * Records an attempt from this client and says whether it is within the rate limit. Every
     * submission counts, accepted or not.
     */
    public function allow(string $clientKey, ?int $now = null): bool
    {
        $now ??= time();
        /** @var \Cake\ORM\Table $table */
        $table = FactoryLocator::get('Table')->get('ContactAttempts');
        $since = DateTime::createFromTimestamp($now - $this->config['rateWindow']);
        $count = $table->find()->where(['client' => $clientKey, 'created >' => $since])->count();
        $table->saveOrFail($table->newEntity(['client' => $clientKey, 'created' => DateTime::createFromTimestamp($now)]));

        return $count < $this->config['rateLimit'];
    }

    /**
     * Deletes attempts older than the rate-limit window and challenges past their expiry.
     */
    public function purge(?int $now = null): void
    {
        $now ??= time();
        FactoryLocator::get('Table')->get('ContactAttempts')
            ->deleteAll(['created <=' => DateTime::createFromTimestamp($now - $this->config['rateWindow'])]);
        FactoryLocator::get('Table')->get('ContactSpentChallenges')
            ->deleteAll(['expires <' => DateTime::createFromTimestamp($now)]);
    }

    private function altcha(): Altcha
    {
        return new Altcha(
            hmacSignatureSecret: hash_hmac('sha256', 'altcha-signature', $this->secret),
            hmacKeySignatureSecret: hash_hmac('sha256', 'altcha-key', $this->secret),
        );
    }
}

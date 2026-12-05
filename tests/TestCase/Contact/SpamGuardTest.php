<?php
declare(strict_types=1);

namespace App\Test\TestCase\Contact;

use App\Contact\GuardFailure;
use App\Contact\SpamGuard;
use Cake\Datasource\FactoryLocator;
use Cake\TestSuite\TestCase;

/**
 * The contact form's spam checks: proof of work, fill time, honeypot and rate limit.
 */
class SpamGuardTest extends TestCase
{
    use SolvesChallengesTrait;

    private SpamGuard $guard;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['ContactAttempts', 'ContactSpentChallenges'] as $table) {
            FactoryLocator::get('Table')->get($table)->deleteAll([]);
        }
        $this->guard = new SpamGuard(str_repeat('k', 64), self::cheapGuardConfig());
    }

    public function testChallengeIsSignedAndCarriesItsIssueTime(): void
    {
        $now = time();
        $challenge = $this->guard->challenge($now);
        $this->assertSame('PBKDF2/SHA-256', $challenge['parameters']['algorithm']);
        $this->assertSame(['t' => $now], $challenge['parameters']['data']);
        $this->assertSame($now + 3600, $challenge['parameters']['expiresAt']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $challenge['signature']);
    }

    public function testASolvedChallengePassesOnce(): void
    {
        $payload = $this->payload($this->guard);
        $this->assertNull($this->guard->verify($payload));
        $this->assertSame(GuardFailure::Replayed, $this->guard->verify($payload), 'a solution is accepted once');
    }

    public function testMissingOrGarbagePayloadFails(): void
    {
        $this->assertSame(GuardFailure::Missing, $this->guard->verify(''));
        $this->assertSame(GuardFailure::Invalid, $this->guard->verify('not base64 !'));
        $this->assertSame(GuardFailure::Invalid, $this->guard->verify(base64_encode('{"challenge": 1}')));
        $this->assertSame(GuardFailure::Invalid, $this->guard->verify(str_repeat('A', 5000)));
    }

    public function testAWrongSolutionFails(): void
    {
        $payload = json_decode((string)base64_decode($this->payload($this->guard)), true);
        $payload['solution']['derivedKey'] = str_repeat('0', 64);
        $this->assertSame(GuardFailure::Invalid, $this->guard->verify(base64_encode((string)json_encode($payload))));
    }

    public function testATamperedChallengeFails(): void
    {
        // Moving the issue time back, to get past the fill-time check, breaks the signature.
        $payload = json_decode((string)base64_decode($this->solve($this->guard->challenge(time()))), true);
        $payload['challenge']['parameters']['data']['t'] = time() - 60;
        $this->assertSame(GuardFailure::Invalid, $this->guard->verify(base64_encode((string)json_encode($payload))));
    }

    public function testAChallengeSignedWithAnotherKeyFails(): void
    {
        $other = new SpamGuard(str_repeat('x', 64), self::cheapGuardConfig());
        $this->assertSame(GuardFailure::Invalid, $this->guard->verify($this->payload($other)));
    }

    public function testAnExpiredChallengeFails(): void
    {
        $this->assertSame(GuardFailure::Expired, $this->guard->verify($this->payload($this->guard, 7200)));
    }

    public function testAFormSentTooQuicklyFails(): void
    {
        $this->assertSame(GuardFailure::TooFast, $this->guard->verify($this->payload($this->guard, 1)));
        $this->assertNull($this->guard->verify($this->payload($this->guard, 3)));
    }

    public function testHoneypot(): void
    {
        $this->assertFalse($this->guard->honeypotTripped([]));
        $this->assertFalse($this->guard->honeypotTripped([SpamGuard::HONEYPOT => '']));
        $this->assertTrue($this->guard->honeypotTripped([SpamGuard::HONEYPOT => 'https://spam.example']));
        $this->assertTrue($this->guard->honeypotTripped([SpamGuard::HONEYPOT => ['x']]));
    }

    public function testRateLimitPerClient(): void
    {
        $now = time();
        $a = $this->guard->clientKey('203.0.113.7');
        $b = $this->guard->clientKey('203.0.113.8');
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($this->guard->allow($a, $now), "attempt $i");
        }
        $this->assertFalse($this->guard->allow($a, $now), 'the sixth in an hour is refused');
        $this->assertTrue($this->guard->allow($b, $now), 'other clients are not affected');
        $this->assertTrue($this->guard->allow($a, $now + 3601), 'allowed again after the window');
    }

    public function testOnlyAKeyedHashOfTheAddressIsStored(): void
    {
        $key = $this->guard->clientKey('203.0.113.7');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $key);
        $this->assertNotSame($key, (new SpamGuard(str_repeat('x', 64), self::cheapGuardConfig()))->clientKey('203.0.113.7'));
        // One IPv6 /64 is one client.
        $this->assertSame($this->guard->clientKey('2001:db8:1:2::1'), $this->guard->clientKey('2001:db8:1:2:ffff::9'));
        $this->assertNotSame($this->guard->clientKey('2001:db8:1:2::1'), $this->guard->clientKey('2001:db8:1:3::1'));

        $this->guard->allow($key);
        $row = FactoryLocator::get('Table')->get('ContactAttempts')->find()->firstOrFail();
        $this->assertSame($key, $row->get('client'));
        $this->assertStringNotContainsString('203.0.113', (string)json_encode($row->toArray()));
    }

    public function testPurgeForgetsOldRecords(): void
    {
        $now = time();
        $this->guard->allow($this->guard->clientKey('203.0.113.7'), $now - 4000);
        $this->guard->allow($this->guard->clientKey('203.0.113.7'), $now);
        $this->assertNull($this->guard->verify($this->payload($this->guard, 10)));

        // An hour later: the first attempt is out of the window, the challenge has expired.
        $this->guard->purge($now + 3595);
        $this->assertSame(1, FactoryLocator::get('Table')->get('ContactAttempts')->find()->count(), 'attempts older than the window go');
        $this->assertSame(0, FactoryLocator::get('Table')->get('ContactSpentChallenges')->find()->count(), 'expired challenges go');
    }
}

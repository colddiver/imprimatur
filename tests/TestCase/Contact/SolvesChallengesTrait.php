<?php
declare(strict_types=1);

namespace App\Test\TestCase\Contact;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Challenge;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\SolveChallengeOptions;
use App\Contact\SpamGuard;

/**
 * Does what the browser's ALTCHA widget does: solves a challenge and makes the form's payload.
 */
trait SolvesChallengesTrait
{
    /**
     * Small proof-of-work costs, so tests solve challenges in milliseconds.
     *
     * @return array<string, int>
     */
    protected static function cheapGuardConfig(array $overrides = []): array
    {
        return $overrides + [
            'powCost' => 1,
            'powCounterMin' => 1,
            'powCounterMax' => 30,
            'challengeTtl' => 3600,
            'minFillSeconds' => 3,
            'rateLimit' => 5,
            'rateWindow' => 3600,
        ];
    }

    /**
     * @param array<string, mixed> $challenge As SpamGuard::challenge() returns it.
     */
    protected function solve(array $challenge): string
    {
        $parsed = Challenge::fromArray($challenge);
        $solution = (new Altcha())->solveChallenge(new SolveChallengeOptions(
            algorithm: new Pbkdf2(),
            challenge: $parsed,
            timeout: 10.0,
        ));
        $this->assertNotNull($solution, 'the challenge can be solved');

        return (new Payload($parsed, $solution))->toBase64();
    }

    /**
     * A solved challenge issued $age seconds ago.
     */
    protected function payload(SpamGuard $guard, int $age = 10): string
    {
        return $this->solve($guard->challenge(time() - $age));
    }
}

<?php
declare(strict_types=1);

namespace App\Test\TestCase\Payment;

use App\Payment\Money;
use App\Payment\PriceCatalog;
use App\Payment\Prices;
use App\Payment\PriceView;
use App\Payment\StripeSignature;
use PHPUnit\Framework\TestCase;

/**
 * Amounts, price descriptions, the rules for charging a price, the webhook signature, and
 * finding the payment buttons in a page.
 */
class PaymentBasicsTest extends TestCase
{
    public function testAmountsAreWrittenForPeople(): void
    {
        $this->assertSame('CA$5', Money::format(500, 'cad'));
        $this->assertSame('$2.50', Money::format(250, 'USD'));
        $this->assertSame('¥500', Money::format(500, 'jpy'), 'yen have no cents');
    }

    public function testPricesDescribeThemselves(): void
    {
        $this->assertSame('CA$5', (new PriceView('a', 'P', 'cad', 500, null, 1, true, false))->amountText());
        $this->assertSame('CA$5 a month', (new PriceView('a', 'P', 'cad', 500, 'month', 1, true, false))->amountText());
        $this->assertSame('CA$20 every 3 months', (new PriceView('a', 'P', 'cad', 2000, 'month', 3, true, false))->amountText());
        $any = new PriceView('a', 'P', 'cad', null, null, 1, true, false);
        $this->assertSame('any amount (CAD)', $any->amountText());
        $this->assertTrue($any->customAmount());
    }

    public function testOnlyAnActivePriceOfTheKeysModeCanBeCharged(): void
    {
        $test = ['tip' => new PriceView('tip', 'P', 'cad', 500, null, 1, true, false), 'old' => new PriceView('old', 'P', 'cad', 500, null, 1, false, false)];
        $this->assertNull((new Prices($test, true, false))->problem('tip'));
        $this->assertStringContainsString('STRIPE_SECRET_KEY', (string)(new Prices($test, false, false))->problem('tip'));
        $this->assertStringContainsString('no price "nope"', (string)(new Prices($test, true, false))->problem('nope'));
        $this->assertStringContainsString('no longer active', (string)(new Prices($test, true, false))->problem('old'));
        $this->assertStringContainsString('a test price, and the site uses a live key', (string)(new Prices($test, true, true))->problem('tip'));
    }

    public function testWebhookSignatures(): void
    {
        $body = '{"id":"evt_1"}';
        $now = 1_800_000_000;
        $header = StripeSignature::header($body, 'whsec_a', $now);
        $this->assertNull(StripeSignature::problem($body, $header, 'whsec_a', $now));
        $this->assertNull(StripeSignature::problem($body, $header . ',v1=deadbeef', 'whsec_a', $now), 'any listed signature may match');
        $this->assertStringContainsString('doesn\'t match', (string)StripeSignature::problem($body, $header, 'whsec_b', $now));
        $this->assertStringContainsString('doesn\'t match', (string)StripeSignature::problem($body . ' ', $header, 'whsec_a', $now));
        $this->assertStringContainsString('too old', (string)StripeSignature::problem($body, $header, 'whsec_a', $now + 301));
        $this->assertSame('no signature', StripeSignature::problem($body, '', 'whsec_a', $now));
        $this->assertStringContainsString('STRIPE_WEBHOOK_SECRET', (string)StripeSignature::problem($body, $header, '', $now));
    }

    public function testPaymentButtonsAreFoundInMarkdown(): void
    {
        $markdown = "Intro.\n\n::payment[Leave a tip]{price=\"tip\" for=\"tip\"}\n\n::payment{price=monthly for=\"  monthly   support \"}\n\n"
            . "Not a button: ::payment{price=\"inline\"}\n\n:::callout\n::payment{price=\"inside\"}\n:::\n\n::button[x]{price=\"nope\"}\n"
            . ":::payment{price=\"three-colons\"}\n:::\n\n::payment{price=\"tip\" for=\"second\"}\n";
        $this->assertSame([
            ['price' => 'tip', 'for' => 'tip'],
            ['price' => 'monthly', 'for' => 'monthly support'],
            ['price' => 'inside', 'for' => 'payment'],
            ['price' => 'tip', 'for' => 'second'],
        ], PriceCatalog::buttonsIn($markdown));
        $this->assertSame(['tip', 'monthly', 'inside'], PriceCatalog::keysIn($markdown));
        $this->assertSame(str_repeat('x', 40), PriceCatalog::purpose(str_repeat('x', 99)));
    }
}

<?php
declare(strict_types=1);

namespace App\Payment;

use RuntimeException;

/**
 * A payment step that can't go on. The message is safe to show to an Admin: it never contains
 * a key or a secret.
 */
class PaymentException extends RuntimeException
{
}

<?php
declare(strict_types=1);

namespace App\Service;

use RuntimeException;

/**
 * An uploaded site icon that can't be used. The message is shown to the person.
 */
class SiteIconException extends RuntimeException
{
}

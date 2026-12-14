<?php

declare(strict_types=1);

namespace App\Integrations\Curlec;

use RuntimeException;

/**
 * A Curlec call worth asking again: it was unreachable, its balance is too low, or the payment is busy.
 */
final class CurlecRequestFailed extends RuntimeException {}

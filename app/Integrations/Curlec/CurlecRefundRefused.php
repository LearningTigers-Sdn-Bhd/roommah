<?php

declare(strict_types=1);

namespace App\Integrations\Curlec;

use RuntimeException;

/**
 * Curlec refused a refund for good. Asking again will not help.
 */
final class CurlecRefundRefused extends RuntimeException {}

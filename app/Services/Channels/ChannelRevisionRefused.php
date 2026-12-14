<?php

declare(strict_types=1);

namespace App\Services\Channels;

use RuntimeException;

/**
 * Thrown when a channel booking revision cannot be applied cleanly and requires admin action.
 */
final class ChannelRevisionRefused extends RuntimeException {}

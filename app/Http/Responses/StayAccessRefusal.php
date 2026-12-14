<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;

final class StayAccessRefusal
{
    public static function response(?int $retryAfter = null): JsonResponse
    {
        return response()->json(
            ['message' => __('Stay access unavailable.')],
            $retryAfter === null ? 404 : 429,
            $retryAfter === null ? [] : ['Retry-After' => (string) $retryAfter],
        );
    }
}

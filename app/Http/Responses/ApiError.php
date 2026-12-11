<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;

/**
 * Standard JSON error envelope for /api/* responses:
 * `{ "error": { "code": "...", "message": "..." } }`.
 */
final class ApiError
{
    /**
     * @param  array<string, list<string>|string>  $headers
     * @param  array<string, mixed>  $details
     */
    public static function response(
        string $code,
        string $message,
        int $status,
        array $headers = [],
        array $details = [],
    ): JsonResponse {
        return response()->json(
            ['error' => ['code' => $code, 'message' => $message, ...$details]],
            $status,
            $headers,
        );
    }
}

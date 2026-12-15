<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Services\Platform\ServiceHealth;
use Illuminate\Http\JsonResponse;

final class HealthController
{
    public function __invoke(ServiceHealth $health): JsonResponse
    {
        $ok = $health->available();

        return response()->json(['ok' => $ok], $ok ? 200 : 503, ['Cache-Control' => 'no-store']);
    }
}

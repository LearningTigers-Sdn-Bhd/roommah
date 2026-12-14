<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\AiAssistant\AiConnection;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AiAssistantServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Relation::morphMap(['ai_connection' => AiConnection::class]);
        RateLimiter::for('ai-api', static function (Request $request): Limit {
            $connection = $request->attributes->get('ai_connection');

            return Limit::perMinute(60)->by($connection instanceof AiConnection ? (string) $connection->id : (string) $request->ip());
        });
    }
}

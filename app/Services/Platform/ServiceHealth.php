<?php

declare(strict_types=1);

namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class ServiceHealth
{
    public function available(): bool
    {
        try {
            $storage = Storage::disk('local');

            return (int) DB::scalar('select 1') === 1
                && (bool) Redis::connection()->ping()
                && Queue::size('default') >= 0
                && Queue::size('door-locks') >= 0
                && is_readable($storage->path(''))
                && is_writable($storage->path(''));
        } catch (Throwable) {
            return false;
        }
    }
}

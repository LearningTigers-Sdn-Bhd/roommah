<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Models\User;
use App\Notifications\Platform\OperationsAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

final class ReportIncident
{
    public function __invoke(Throwable $error, bool $job = false): void
    {
        $category = $job ? 'Queue job failed' : 'Application exception';
        $reference = substr(hash('sha256', $category.$error::class.$error->getFile().$error->getLine()), 0, 16);
        $context = ['reference' => $reference, 'type' => $error::class, 'file' => basename($error->getFile()), 'line' => $error->getLine(), 'trace' => self::frames($error)];

        try {
            Log::channel('daily')->error($category, $context);
            if (! Cache::add('incident:'.$reference, true, 900)) {
                return;
            }

            $admins = User::query()->where('is_admin', true)->whereNull('deactivated_at')->get();
            foreach ($admins as $admin) {
                try {
                    Notification::sendNow($admin, new OperationsAlert($category, $reference));
                } catch (Throwable $failure) {
                    error_log('Roommah admin notification failed '.$reference.' '.$failure::class);
                }
            }
        } catch (Throwable $failure) {
            // Never recurse through the exception handler when Redis, mail or the log volume is unavailable.
            error_log('Roommah alert delivery failed '.$reference.' '.$failure::class);
        }
    }

    /**
     * File and line of each frame, without arguments or messages, which can hold guest data.
     *
     * @return list<string>
     */
    private static function frames(Throwable $error): array
    {
        $root = base_path().DIRECTORY_SEPARATOR;

        return array_map(
            static fn (array $frame): string => str_replace($root, '', ($frame['file'] ?? '[internal]').':'.($frame['line'] ?? 0)),
            array_slice($error->getTrace(), 0, 20),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Onboarding\SendOnboardingReminder;
use App\Services\Onboarding\DueReminders;
use Illuminate\Console\Command;
use Throwable;

final class SendOnboardingReminders extends Command
{
    protected $signature = 'onboarding:send-reminders';

    protected $description = 'Remind owners to finish setting up their property';

    public function handle(DueReminders $due, SendOnboardingReminder $send): int
    {
        $at = now();
        $sent = $failed = 0;

        foreach ($due->candidates($at)->select('id')->lazyById(100) as $property) {
            try {
                $sent += (int) $send($property->id, $at);
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $this->info(__(':count onboarding reminders queued.', ['count' => $sent]));
        if ($failed > 0) {
            $this->error(__(':count onboarding reminders failed. Check the application error log.', ['count' => $failed]));
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}

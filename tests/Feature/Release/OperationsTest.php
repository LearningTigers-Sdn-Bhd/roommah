<?php

declare(strict_types=1);

use App\Actions\Platform\ReportIncident;
use App\Models\User;
use App\Notifications\Platform\OperationsAlert;
use App\Services\Platform\ProductionSettings;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

test('production refuses unsafe settings', function (string $key, mixed $value): void {
    config(['app.debug' => false, 'app.debug_requested' => false, 'queue.default' => 'redis', 'session.driver' => 'redis',
        'cache.default' => 'redis', 'ttlock.queue_connection' => 'redis', 'queue.connections.redis.retry_after' => 720]);
    ProductionSettings::verify();
    config([$key => $value]);
    expect(fn () => ProductionSettings::verify())->toThrow(RuntimeException::class);
})->with([['app.debug_requested', true], ['app.debug', true], ['app.key', ''], ['guests.index_key', null],
    ['cache.default', 'file'], ['session.driver', 'cookie'], ['queue.default', 'sync'], ['queue.connections.redis.retry_after', 600]]);

test('health checks expose only availability', function (): void {
    Storage::fake('local');
    Redis::shouldReceive('connection->ping')->once()->andReturn(true);
    $this->getJson('/up')->assertOk()->assertExactJson(['ok' => true]);
});

test('health checks conceal dependency failures', function (): void {
    Redis::shouldReceive('connection')->once()->andThrow(new RuntimeException('sensitive connection detail'));
    $this->getJson('/up')->assertStatus(503)->assertExactJson(['ok' => false]);
});

test('failed jobs notify active admins once without payloads', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $inactive = User::factory()->admin()->create(['deactivated_at' => now()]);
    $staff = User::factory()->create();
    $this->app->detectEnvironment(fn (): string => 'staging');
    $problem = new RuntimeException('sensitive job detail');
    $event = new JobFailed('redis', Mockery::mock(Job::class, ['getJobId' => 'failed-job']), $problem);
    event($event);
    event($event);
    Notification::assertSentToTimes($admin, OperationsAlert::class, 1);
    Notification::assertNotSentTo([$inactive, $staff], OperationsAlert::class);
    Notification::assertSentTo($admin, OperationsAlert::class, fn (OperationsAlert $notice): bool => ! str_contains(serialize($notice), $problem->getMessage()));
    app(ReportIncident::class)($problem);
    Notification::assertSentToTimes($admin, OperationsAlert::class, 2);
});

test('incident logs keep the location trail without the message', function (): void {
    Log::shouldReceive('channel')->with('daily')->andReturnSelf();
    Log::shouldReceive('error')->once()->with('Application exception', Mockery::on(function (array $context): bool {
        $trail = implode("\n", $context['trace']);

        return $context['trace'] !== [] && str_contains($trail, 'vendor/')
            && ! str_contains($trail, base_path()) && ! str_contains(json_encode($context), 'guest secret');
    }));

    app(ReportIncident::class)(new RuntimeException('guest secret'));
});

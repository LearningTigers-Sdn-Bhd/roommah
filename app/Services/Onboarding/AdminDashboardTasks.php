<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Data\Onboarding\AdminDashboardTask;
use App\Enums\Accounts\SignInResult;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Channels\ChannelConnectionStatus;
use App\Enums\Channels\ChannelPropertyStatus;
use App\Enums\Notifications\MailStatus;
use App\Enums\Property\PropertyStatus;
use App\Models\Accounts\SignInEvent;
use App\Models\Notifications\MailEvent;
use App\Models\Property\Property;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class AdminDashboardTasks
{
    /** @return list<AdminDashboardTask> */
    public function __invoke(): array
    {
        $idleSince = now()->subDays(14);
        $date = now()->startOfDay()->subDays(6);
        $tasks = [
            ...$this->overdueAudits(),
            ...$this->channelErrors(),
            new AdminDashboardTask('approval', __('Waiting for approval'),
                Property::query()->where('status', PropertyStatus::PendingApproval)->count(), $this->propertiesUrl(PropertyStatus::PendingApproval)),
            new AdminDashboardTask('onboarding-idle', __('Stuck in onboarding'),
                Property::query()->where('status', PropertyStatus::Onboarding)
                    ->whereRaw('coalesce(onboarding_last_activity_at, onboarding_started_at, created_at) <= ?', [$idleSince])->count(),
                $this->propertiesUrl(PropertyStatus::Onboarding)),
        ];

        foreach ([MailStatus::Bounced, MailStatus::Failed] as $status) {
            $tasks[] = new AdminDashboardTask('mail-'.$status->value, $status === MailStatus::Bounced ? __('Bounced email') : __('Failed email'),
                MailEvent::query()->where('status', $status)->where('sent_at', '>=', $date)->count(),
                route('admin.mail-log.index', ['status' => $status, 'from' => $date->toDateString()], absolute: false),
            );
        }

        $from = now()->subDay()->startOfDay();
        $tasks[] = new AdminDashboardTask('signin-lockouts', __('Sign-in lockouts'),
            SignInEvent::query()->where('result', SignInResult::LockedOut)->where('occurred_at', '>=', $from)->count(),
            route('admin.sign-in-log.index', ['result' => SignInResult::LockedOut, 'from' => $from->toDateString()], absolute: false));

        array_push($tasks, ...$this->quietProperties());

        return array_values(array_filter($tasks, static fn (AdminDashboardTask $task): bool => $task->count > 0));
    }

    /** @return list<AdminDashboardTask> */
    private function overdueAudits(): array
    {
        $rows = DB::table('properties as p')->join('property_settings as s', 's.property_id', '=', 'p.id')
            ->join('business_dates as d', 'd.property_id', '=', 'p.id')
            ->where('p.status', PropertyStatus::Live)
            ->whereIn('d.status', [BusinessDateStatus::Open, BusinessDateStatus::Auditing])
            ->select('p.id', 'p.code', 'p.name')
            ->selectRaw('(?::timestamptz AT TIME ZONE s.time_zone)::date - d.date as days_behind', [now()->toIso8601String()]);

        return array_values(DB::query()->fromSub($rows, 'audits')->where('days_behind', '>', 1)
            ->orderByDesc('days_behind')->orderBy('name')->orderBy('id')->get()
            ->map(fn (object $row): AdminDashboardTask => $this->propertyTask('audit-overdue', __('Night audit'), $row->code, $row->name, (int) $row->days_behind))
            ->all());
    }

    /** @return list<AdminDashboardTask> */
    private function channelErrors(): array
    {
        $rows = DB::table('channel_properties as setting')->join('properties as p', 'p.id', '=', 'setting.property_id')
            ->leftJoin('channel_connections as channel', static fn (JoinClause $join) => $join
                ->on('channel.channel_property_id', '=', 'setting.id')->where('channel.status', ChannelConnectionStatus::Error))
            ->selectRaw('p.code, p.name, greatest(1, count(channel.id)) as error_count')->groupBy('p.id', 'setting.status')
            ->havingRaw('count(channel.id) > 0 OR setting.status = ?', [ChannelPropertyStatus::Error->value])
            ->orderBy('p.name')->orderBy('p.id')->get();

        return array_values($rows->map(static fn (object $row): AdminDashboardTask => new AdminDashboardTask(
            'channel-errors', __('Channel errors'), (int) $row->error_count,
            route('admin.properties.channels.show', ['property' => (string) $row->code], absolute: false), (string) $row->code, $row->name,
        ))->all());
    }

    /** @return list<AdminDashboardTask> */
    private function quietProperties(): array
    {
        $since = now()->subDays(14);
        $rows = DB::table('properties as p')->where('p.status', PropertyStatus::Live)->where('p.went_live_at', '<=', $since)
            ->whereNotExists(static fn ($query) => $query->selectRaw('1')->from('reservations as r')
                ->whereColumn('r.property_id', 'p.id')->where('r.created_at', '>=', $since))
            ->orderBy('p.name')->orderBy('p.id')->get(['p.code', 'p.name']);

        return array_values($rows->map(fn (object $row): AdminDashboardTask => $this->propertyTask('bookings-quiet', __('No new bookings'), $row->code, $row->name))->all());
    }

    private function propertyTask(string $key, string $label, string $code, string $name, ?int $daysBehind = null): AdminDashboardTask
    {
        return new AdminDashboardTask($key, $label, 1, route('admin.properties.show', ['property' => $code], absolute: false), $code, $name, $daysBehind);
    }

    private function propertiesUrl(PropertyStatus $status): string
    {
        return route('admin.properties.index', ['status' => $status], absolute: false);
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditStepStatus;
use App\Models\NightAudit\NightAudit;
use App\Services\NightAudit\AuditOwnership;
use App\Services\NightAudit\DailyRevenueQuery;
use App\Services\NightAudit\StatisticsCalculator;
use Illuminate\Support\Facades\DB;
use LogicException;

final class SnapshotStatistics implements AuditSnapshot
{
    public function __construct(private StatisticsCalculator $statistics, private DailyRevenueQuery $revenue) {}

    public function __invoke(NightAudit $audit, AuditOwnership $owner): void
    {
        DB::transaction(function () use ($audit, $owner): void {
            $date = $owner->lockForAudit($audit)->date;
            $running = $audit->steps()->where('property_id', $audit->property_id)->where('step', AuditStep::SnapshotStatistics)
                ->where('status', AuditStepStatus::Running)->exists();

            if (! $running) {
                throw new LogicException('Statistics can only be written by the active snapshot step.');
            }

            $property = $audit->property;
            $revenue = $this->revenue->forDate($property, $date);
            $figures = $this->statistics->forDate($property, $date, $revenue['room'], $revenue['day']);
            $key = ['property_id' => $property->id, 'business_date' => $date->toDateString()];
            $now = now();
            DB::table('daily_statistics')->upsert([[...$key, ...$figures['totals'], 'created_at' => $now, 'updated_at' => $now]],
                array_keys($key), [...array_keys($figures['totals']), 'updated_at']);

            $this->replaceRows('daily_revenue', $key, 'transaction_code_id', $revenue['rows'], ['amount', 'line_count']);
            $this->replaceRows('daily_room_type_statistics', $key, 'room_type_id', $figures['roomTypes'], ['available', 'sold']);
        });
    }

    public function exists(NightAudit $audit): bool
    {
        // This row commits with both breakdowns and the completed snapshot step, even on a day with no revenue.
        return DB::table('daily_statistics')->where('property_id', $audit->property_id)
            ->where('business_date', $audit->businessDate->date->toDateString())->exists();
    }

    /**
     * @param  array{property_id: int, business_date: string}  $key
     * @param  array<int, array<string, int|string>>  $rows
     * @param  non-empty-string  $foreignKey
     * @param  list<string>  $fields
     */
    private function replaceRows(string $table, array $key, string $foreignKey, array $rows, array $fields): void
    {
        DB::table($table)->where($key)->whereNotIn($foreignKey, array_keys($rows))->delete();
        $now = now();
        $records = [];

        foreach ($rows as $id => $row) {
            $records[] = [...$key, $foreignKey => $id, ...$row, 'created_at' => $now, 'updated_at' => $now];
        }

        if ($records !== []) {
            DB::table($table)->upsert($records, [...array_keys($key), $foreignKey], [...$fields, 'updated_at']);
        }
    }
}

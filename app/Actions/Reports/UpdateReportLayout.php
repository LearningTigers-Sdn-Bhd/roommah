<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reports\ReportLayout;
use App\Models\User;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportLayoutResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the orientation and the full column list of a report for the property, in one transaction. The list must hold
 * exactly the columns of the report, each once, with at least one visible. An alignment equal to the code default is
 * saved as null, so a later change of the default still shows.
 */
final class UpdateReportLayout
{
    public function __construct(private ReportLayoutResolver $resolver) {}

    /**
     * @param  list<array{key: string, visible: bool, align?: string|null}>  $columns
     *
     * @throws ValidationException
     */
    public function __invoke(User $actor, Property $property, ReportDefinition $report, PageOrientation $orientation, array $columns): void
    {
        $layoutData = $this->resolver->fromDraft($property, $report, $orientation, $columns);

        DB::transaction(function () use ($actor, $property, $report, $layoutData): void {
            $layout = ReportLayout::query()
                ->where('property_id', $property->id)
                ->where('report_key', $report->key()->value)
                ->lockForUpdate()
                ->first() ?? new ReportLayout(['report_key' => $report->key()->value]);

            $layout->property_id = $property->id;
            $layout->orientation = $layoutData->orientation;
            $layout->save();

            $layout->columns()->delete();
            $layout->columns()->createMany(array_map(
                static fn ($column, int $position): array => [
                    'column_key' => $column->key,
                    'position' => $position,
                    'is_visible' => $column->visible,
                    'align' => $column->align === $column->defaultAlign ? null : $column->align,
                ],
                $layoutData->columns,
                array_keys($layoutData->columns),
            ));

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('report_layout.updated')
                ->withProperties(['property_id' => $property->id, 'report_key' => $report->key()->value])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Report layout updated');
        });
    }

    /**
     * The alignments a stored layout may hold, for the form request.
     *
     * @return list<string>
     */
    public static function aligns(): array
    {
        return array_map(static fn (ColumnAlign $align): string => $align->value, ColumnAlign::cases());
    }
}

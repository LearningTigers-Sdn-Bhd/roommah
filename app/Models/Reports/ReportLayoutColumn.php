<?php

declare(strict_types=1);

namespace App\Models\Reports;

use App\Enums\Reports\ColumnAlign;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One column of a saved report layout: its stable key, its place in the order, whether it shows and an optional
 * alignment override (null means the code default).
 *
 * @property int $id
 * @property int $report_layout_id
 * @property string $column_key
 * @property int $position
 * @property bool $is_visible
 * @property ColumnAlign|null $align
 */
#[Fillable(['column_key', 'position', 'is_visible', 'align'])]
final class ReportLayoutColumn extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'report_layout_id' => 'integer',
            'position' => 'integer',
            'is_visible' => 'boolean',
            'align' => ColumnAlign::class,
        ];
    }

    /**
     * @return BelongsTo<ReportLayout, $this>
     */
    public function layout(): BelongsTo
    {
        return $this->belongsTo(ReportLayout::class, 'report_layout_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Models\BookingEngine;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One image slot of a template, such as the hero image.
 *
 * @property int $id
 * @property int $site_template_id
 * @property string $key
 * @property string $label
 * @property bool $required
 * @property int $position
 */
#[Fillable(['key', 'label', 'required', 'position'])]
final class SiteTemplateSlot extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['required' => 'boolean'];
    }

    /**
     * @return BelongsTo<SiteTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(SiteTemplate::class, 'site_template_id');
    }
}

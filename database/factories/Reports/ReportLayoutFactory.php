<?php

declare(strict_types=1);

namespace Database\Factories\Reports;

use App\Enums\Reports\PageOrientation;
use App\Models\Property\Property;
use App\Models\Reports\ReportLayout;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportLayout>
 */
final class ReportLayoutFactory extends Factory
{
    protected $model = ReportLayout::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'report_key' => 'arrivals',
            'orientation' => PageOrientation::Portrait,
        ];
    }
}

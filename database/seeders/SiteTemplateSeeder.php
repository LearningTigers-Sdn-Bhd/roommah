<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BookingEngine\SiteTemplateStatus;
use App\Enums\BookingEngine\SiteTemplateType;
use App\Models\BookingEngine\SiteTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class SiteTemplateSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (['island-resort' => 'Island resort', 'city-hotel' => 'City hotel'] as $key => $name) {
                $template = SiteTemplate::query()->firstOrCreate(['key' => $key], [
                    'name' => $name,
                    'type' => SiteTemplateType::Standard,
                    'status' => SiteTemplateStatus::Draft,
                    'allows_main_color' => true,
                ]);

                if ($template->wasRecentlyCreated) {
                    $template->slots()->createMany([
                        ['key' => 'hero', 'label' => 'Hero image', 'required' => true, 'position' => 0],
                        ['key' => 'logo', 'label' => 'Logo', 'required' => false, 'position' => 1],
                        ['key' => 'about', 'label' => 'About image', 'required' => $key === 'island-resort', 'position' => 2],
                        ['key' => 'icon', 'label' => 'Icon', 'required' => false, 'position' => 3],
                    ]);
                }
            }
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\Registration\RegistrationCardField;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCardFieldSetting;
use Illuminate\Support\Facades\DB;

final class SeedRegistrationCardFields
{
    /**
     * Create missing registration card field rows without overwriting existing edits.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            /** @var list<string> $existing */
            $existing = RegistrationCardFieldSetting::query()
                ->where('property_id', $property->id)
                ->pluck('field')
                ->map(static fn (mixed $value): string => $value instanceof RegistrationCardField ? $value->value : (string) $value)
                ->all();

            foreach (RegistrationCardField::cases() as $position => $field) {
                if (in_array($field->value, $existing, true)) {
                    continue;
                }

                $setting = new RegistrationCardFieldSetting([
                    'field' => $field,
                    'visibility' => $field->defaultVisibility(),
                    'position' => $position,
                ]);
                $setting->property_id = $property->id;
                $setting->save();
            }
        });
    }
}

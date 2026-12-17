<?php

declare(strict_types=1);

namespace App\Data\Property;

use App\Enums\Property\Locale;
use App\Enums\Property\WeekendNights;
use App\Models\Property\PropertySetting;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PropertySettingData extends Data
{
    public function __construct(
        public string $currency,
        public string $time_zone,
        public Locale $default_locale,
        public string $check_in_time,
        public string $check_out_time,
        public int $arrival_grace_minutes,
        public bool $auto_assign_rooms,
        public WeekendNights $weekend_nights,
        public bool $allow_support_access,
        public bool $allow_support_money_corrections,
        public ?int $id_document_retention_days = null,
        public bool $auto_audit_enabled = false,
        public string $audit_time = '02:00',
        public string $missed_arrival_policy = 'keep_as_late_arrival',
        public string $overdue_departure_policy = 'block',
    ) {}

    public static function fromSetting(PropertySetting $setting): self
    {
        return new self(
            currency: $setting->currency,
            time_zone: $setting->time_zone,
            default_locale: $setting->default_locale,
            check_in_time: substr($setting->check_in_time, 0, 5),
            check_out_time: substr($setting->check_out_time, 0, 5),
            arrival_grace_minutes: $setting->arrival_grace_minutes,
            auto_assign_rooms: $setting->auto_assign_rooms,
            weekend_nights: $setting->weekend_nights,
            allow_support_access: $setting->allow_support_access,
            allow_support_money_corrections: $setting->allow_support_money_corrections,
            id_document_retention_days: $setting->id_document_retention_days,
            auto_audit_enabled: $setting->auto_audit_enabled,
            audit_time: substr($setting->audit_time, 0, 5),
            missed_arrival_policy: $setting->missed_arrival_policy->value,
            overdue_departure_policy: $setting->overdue_departure_policy->value,
        );
    }
}

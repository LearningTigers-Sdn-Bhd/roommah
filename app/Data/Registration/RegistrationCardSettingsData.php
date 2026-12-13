<?php

declare(strict_types=1);

namespace App\Data\Registration;

use App\Enums\Registration\RegistrationCardHeader;
use App\Enums\Registration\RegistrationCardScope;
use App\Models\Property\PropertySetting;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RegistrationCardSettingsData extends Data
{
    public function __construct(
        public RegistrationCardScope $registration_card_scope,
        public bool $card_required_for_check_in,
        public RegistrationCardHeader $registration_card_header,
        public string $security_deposit_amount,
        public ?int $id_document_retention_days,
        public string $currency,
        public bool $core_settings_locked,
    ) {}

    public static function fromSetting(PropertySetting $setting, bool $coreSettingsLocked): self
    {
        return new self(
            registration_card_scope: $setting->registration_card_scope,
            card_required_for_check_in: $setting->card_required_for_check_in,
            registration_card_header: $setting->registration_card_header,
            security_deposit_amount: $setting->security_deposit_amount,
            id_document_retention_days: $setting->id_document_retention_days,
            currency: $setting->currency,
            core_settings_locked: $coreSettingsLocked,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Data\Registration;

use App\Enums\Registration\FieldVisibility;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Services\Registration\RegistrationCardFieldRules;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RegistrationCardFieldData extends Data
{
    public function __construct(
        public string $field,
        public string $label,
        public string $group,
        public string $groupLabel,
        public string $visibility,
        public bool $displayOnly,
        public bool $canHide,
        public bool $canRequire,
        public ?string $note,
    ) {}

    public static function fromModel(
        RegistrationCardFieldSetting $setting,
        Property $property,
        RegistrationCardFieldRules $rules,
        ?bool $nationalityNeeded = null,
    ): self {
        $field = $setting->field;
        $allowed = $rules->allowedFor($property, $field, $nationalityNeeded);

        return new self(
            field: $field->value,
            label: $field->label(),
            group: $field->group()->value,
            groupLabel: $field->group()->label(),
            visibility: $setting->visibility->value,
            displayOnly: $field->isDisplayOnly(),
            canHide: in_array(FieldVisibility::Hidden, $allowed, true),
            canRequire: ! $field->isDisplayOnly()
                && in_array(FieldVisibility::Required, $allowed, true)
                && in_array(FieldVisibility::Optional, $allowed, true),
            note: $rules->noteFor($property, $field, $nationalityNeeded),
        );
    }
}

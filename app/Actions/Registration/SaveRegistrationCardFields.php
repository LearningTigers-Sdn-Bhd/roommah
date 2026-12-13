<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Enums\Registration\RegistrationCardFieldGroup;
use App\Enums\Registration\RegistrationCardHeader;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\User;
use App\Services\Registration\RegistrationCardFieldRules;
use Illuminate\Support\Facades\DB;

final class SaveRegistrationCardFields
{
    public function __construct(
        private RegistrationCardFieldRules $rules,
    ) {}

    /**
     * Save visibility, card order, and header. Returns false without writing on rule violation.
     *
     * @param  array<string, FieldVisibility>  $visibilities
     * @param  list<RegistrationCardField>  $order
     */
    public function __invoke(
        Property $property,
        User $actor,
        array $visibilities,
        array $order,
        RegistrationCardHeader $header,
    ): bool {
        if (! $this->keepsGroupsTogether($order)) {
            return false;
        }

        return DB::transaction(function () use ($property, $actor, $visibilities, $order, $header): bool {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);
            $settingsRow = $property->settings()->lockForUpdate()->first();

            if ($settingsRow === null) {
                return false;
            }

            $fields = RegistrationCardFieldSetting::query()
                ->where('property_id', $property->id)
                ->get()
                ->keyBy(static fn (RegistrationCardFieldSetting $setting): string => $setting->field->value);

            $positions = array_flip(array_map(
                static fn (RegistrationCardField $field): string => $field->value,
                $order,
            ));

            if (count($positions) !== count(RegistrationCardField::cases())) {
                return false;
            }

            $nationalityNeeded = $this->rules->nationalityIsNeededForTax($property);

            foreach (RegistrationCardField::cases() as $field) {
                $visibility = $visibilities[$field->value] ?? null;

                if (
                    $visibility === null
                    || ! $fields->has($field->value)
                    || ! array_key_exists($field->value, $positions)
                    || ! in_array($visibility, $this->rules->allowedFor($property, $field, $nationalityNeeded), true)
                ) {
                    return false;
                }
            }

            $before = [];
            $after = [];

            foreach ($fields as $key => $setting) {
                if ($setting->visibility !== $visibilities[$key]) {
                    $before[$key] = $setting->visibility->value;
                    $after[$key] = $visibilities[$key]->value;
                    $setting->update(['visibility' => $visibilities[$key]]);
                }
            }

            $orderBefore = $fields
                ->sortBy('position')
                ->map(static fn (RegistrationCardFieldSetting $setting): string => $setting->field->value)
                ->values()
                ->all();

            foreach ($fields as $key => $setting) {
                if ($setting->position !== $positions[$key]) {
                    $setting->update(['position' => $positions[$key]]);
                }
            }

            $headerBefore = $settingsRow->registration_card_header;

            if ($headerBefore !== $header) {
                $settingsRow->update(['registration_card_header' => $header]);
            }

            $orderAfter = array_map(
                static fn (RegistrationCardField $field): string => $field->value,
                $order,
            );

            if ($after === [] && $orderBefore === $orderAfter && $headerBefore === $header) {
                return true;
            }

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('registration_card_fields.updated')
                ->withProperties([
                    'before' => $before,
                    'after' => $after,
                    'order' => $orderBefore === $orderAfter ? null : ['before' => $orderBefore, 'after' => $orderAfter],
                    'header' => $headerBefore === $header ? null : ['before' => $headerBefore->value, 'after' => $header->value],
                ])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Registration card fields updated');

            return true;
        });
    }

    /**
     * @param  list<RegistrationCardField>  $order
     */
    private function keepsGroupsTogether(array $order): bool
    {
        $groups = array_map(
            static fn (RegistrationCardFieldGroup $group): string => $group->value,
            RegistrationCardFieldGroup::cases(),
        );
        $previous = -1;

        foreach ($order as $field) {
            $current = array_search($field->group()->value, $groups, true);

            if ($current === false || $current < $previous) {
                return false;
            }

            $previous = $current;
        }

        return true;
    }
}

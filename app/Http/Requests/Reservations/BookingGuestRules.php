<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Staff\PermissionEnum;
use App\Http\Requests\Guests\GuestProfileRules;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Guests\CountryOptions;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validation rules and after-checks for the guests section of StoreBookingRequest.
 */
final class BookingGuestRules
{
    public function __construct(private CountryOptions $countries) {}

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(string $phoneRegion): array
    {
        $prefixed = [];

        foreach (GuestProfileRules::for($phoneRegion, nameRequired: false, countries: $this->countries) as $field => $rules) {
            $prefixed['guests.*.'.$field] = $rules;
        }

        return [
            'guests' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'guests.*.guest_id' => ['nullable', 'integer', 'min:1'],
            'guests.*.update_profile' => ['nullable', 'boolean'],
            'guests.*.stays_in' => ['nullable', 'integer', 'min:0', 'max:999'],
            ...$prefixed,
            'guests.*.identity_type' => ['nullable', 'required_with:guests.*.identity_number', 'string', Rule::enum(IdentityDocumentType::class)],
            'guests.*.identity_number' => ['nullable', 'string', 'min:4', 'max:40'],
            'guests.*.identity_country_code' => ['nullable', 'string', Rule::in($this->countries->codes())],
        ];
    }

    /**
     * @param  array<int|string, mixed>  $guests
     */
    public function validateGuests(Validator $validator, Property $property, User $user, array $guests): void
    {
        $canManageGuests = $user->can(PermissionEnum::GuestsManage->value);
        $canViewDocs = $user->can(PermissionEnum::GuestsViewDocuments->value);

        foreach ($guests as $index => $tab) {
            if (! is_array($tab)) {
                continue;
            }

            if ((int) $index > 0 && ! isset($tab['stays_in'])) {
                $validator->errors()->add("guests.{$index}.stays_in", __('Choose the unit this guest stays in.'));
            }

            $this->checkNationality($validator, $property, $index, $tab, $canManageGuests);
            $this->checkIdentity($validator, $index, $tab, $canViewDocs);

            if ($canManageGuests) {
                continue;
            }

            if (empty($tab['guest_id'])) {
                $validator->errors()->add("guests.{$index}.full_name", __('Pick an existing guest.'));
            } elseif (! empty($tab['update_profile'])) {
                $validator->errors()->add("guests.{$index}.update_profile", __('You may not change a guest\'s profile.'));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $tab
     */
    private function checkIdentity(Validator $validator, int|string $index, array $tab, bool $canViewDocs): void
    {
        $key = "guests.{$index}.identity_number";
        if ($validator->errors()->has($key) || blank($tab['identity_number'] ?? null) || ! empty($tab['guest_id'])) {
            return;
        }

        if (! $canViewDocs) {
            $validator->errors()->add($key, __('You may not add an ID.'));
        } elseif (($tab['identity_type'] ?? null) === IdentityDocumentType::MyKad->value && preg_match('/^\d{12}$/', (string) $tab['identity_number']) !== 1) {
            $validator->errors()->add($key, __('A MyKad number has 12 digits.'));
        }
    }

    /**
     * @param  array<string, mixed>  $tab
     */
    private function checkNationality(Validator $validator, Property $property, int|string $index, array $tab, bool $canManageGuests): void
    {
        $key = "guests.{$index}.nationality_code";

        if (empty($tab['guest_id'])) {
            if (blank($tab['nationality_code'] ?? null)) {
                $validator->errors()->add($key, __('Pick the nationality.'));
            }

            return;
        }

        if (! empty($tab['update_profile']) && array_key_exists('nationality_code', $tab)) {
            if (blank($tab['nationality_code'])) {
                $validator->errors()->add($key, __('Pick the nationality.'));
            }

            return;
        }

        $guestId = filter_var($tab['guest_id'], FILTER_VALIDATE_INT);

        if ($guestId === false || $guestId < 1) {
            return;
        }

        $guest = Guest::query()->where('property_id', $property->id)->find($guestId);

        if ($guest === null || filled($guest->nationality_code)) {
            return;
        }

        if ($canManageGuests) {
            $validator->errors()->add($key, __('This guest has no nationality. Pick one and turn on Update guest profile.'));
        } else {
            $validator->errors()->add("guests.{$index}.full_name", __('This guest has no nationality. Ask someone who can edit guests to add it.'));
        }
    }
}

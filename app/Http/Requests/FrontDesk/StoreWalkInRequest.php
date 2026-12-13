<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Data\FrontDesk\WalkInCollectData;
use App\Data\Reservations\NewBookingData;
use App\Enums\Staff\PermissionEnum;
use App\Http\Requests\Reservations\BookingGuestRules;
use App\Http\Requests\Reservations\BookingInputMapper;
use App\Http\Requests\Reservations\BookingLineRules;
use App\Http\Requests\Reservations\BookingStayRules;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\User;
use App\Services\Guests\IdentityNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

final class StoreWalkInRequest extends FormRequest
{
    private ?BookingSource $resolvedSource = null;

    private bool $sourceLoaded = false;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $guests = $this->input('guests');

        if (! is_array($guests)) {
            return;
        }

        $normalizer = new IdentityNumber;

        foreach ($guests as $index => $tab) {
            if (is_array($tab) && is_string($tab['identity_number'] ?? null)) {
                $guests[$index]['identity_number'] = $normalizer->normalize($tab['identity_number']);
            }
        }

        $this->merge(['guests' => $guests]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(
        BookingStayRules $stayRules,
        BookingGuestRules $guestRules,
        BookingLineRules $lineRules,
    ): array {
        $property = $this->property();

        return [
            ...$stayRules->rules($property),
            ...$guestRules->rules($property->country_code ?? 'MY'),
            ...$lineRules->rules(),
            'without_card' => ['nullable', 'boolean'],
            ...($this->canRecordPayment() ? [
                'collect_room_charges' => ['nullable', 'boolean'],
                'collect_deposit' => ['nullable', 'boolean'],
                'payment_method_id' => [
                    Rule::requiredIf(fn (): bool => $this->paymentAsked()),
                    'nullable',
                    'integer',
                    Rule::exists('payment_methods', 'id')->where('property_id', $property->id),
                ],
                'reference' => ['nullable', 'string', 'max:100'],
                'expected_total' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            ] : []),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(
        BookingStayRules $stayRules,
        BookingGuestRules $guestRules,
        BookingLineRules $lineRules,
    ): array {
        return [function (Validator $validator) use ($stayRules, $guestRules, $lineRules): void {
            $property = $this->property();
            /** @var User $user */
            $user = $this->user();
            $source = $this->bookingSource();

            $guestRules->validateGuests($validator, $property, $user, is_array($this->input('guests')) ? $this->input('guests') : []);
            $stayRules->validateSource($validator, $source, $this->all());
            $lineRules->validateLines($validator, $property, $source, is_array($this->input('lines')) ? $this->input('lines') : []);

            if ($source !== null && ! $source->type->isWalkIn()) {
                $validator->errors()->add('booking_source_id', __('A walk-in uses the Walk-in booking source.'));
            }

            if ($validator->errors()->isEmpty() && $this->paymentAsked() && $this->methodNeedsReference() && blank($this->input('reference'))) {
                $validator->errors()->add('reference', __('This payment method needs a reference.'));
            }
        }];
    }

    public function toBookingData(BookingInputMapper $mapper): NewBookingData
    {
        $source = $this->bookingSource() ?? throw new LogicException('Booking source must be validated first.');

        return $mapper->map($this->property(), $source, $this->validated());
    }

    /**
     * @return list<int>
     */
    public function unitsPerLine(BookingInputMapper $mapper): array
    {
        $lines = $this->validated('lines');

        return $mapper->unitsPerLine($this->property(), is_array($lines) ? $lines : []);
    }

    public function paymentChoice(): ?WalkInCollectData
    {
        if (! $this->paymentAsked()) {
            return null;
        }

        $validated = $this->validated();

        return new WalkInCollectData(
            roomCharges: (bool) ($validated['collect_room_charges'] ?? false),
            deposit: (bool) ($validated['collect_deposit'] ?? false),
            paymentMethodId: (int) $validated['payment_method_id'],
            reference: isset($validated['reference']) && is_string($validated['reference']) && trim($validated['reference']) !== ''
                ? trim($validated['reference'])
                : null,
            expectedTotal: (string) ($validated['expected_total'] ?? ''),
        );
    }

    public function withoutCard(): bool
    {
        /** @var User $user */
        $user = $this->user();

        return (bool) $this->validated('without_card', false)
            && $user->can(PermissionEnum::FrontDeskCheckInWithoutCard->value);
    }

    private function canRecordPayment(): bool
    {
        /** @var User $user */
        $user = $this->user();

        return $user->can(PermissionEnum::PaymentRecord->value);
    }

    private function paymentAsked(): bool
    {
        return $this->canRecordPayment()
            && ($this->boolean('collect_room_charges') || $this->boolean('collect_deposit'));
    }

    private function methodNeedsReference(): bool
    {
        $id = filter_var($this->input('payment_method_id'), FILTER_VALIDATE_INT);

        if ($id === false || $id < 1) {
            return false;
        }

        return PaymentMethod::query()
            ->where('property_id', $this->property()->id)
            ->whereKey($id)
            ->where('requires_reference', true)
            ->exists();
    }

    private function bookingSource(): ?BookingSource
    {
        if (! $this->sourceLoaded) {
            $this->sourceLoaded = true;
            $sourceId = filter_var($this->input('booking_source_id'), FILTER_VALIDATE_INT);

            $this->resolvedSource = ($sourceId === false || $sourceId < 1)
                ? null
                : BookingSource::query()
                    ->where('property_id', $this->property()->id)
                    ->active()
                    ->find($sourceId);
        }

        return $this->resolvedSource;
    }

    private function property(): Property
    {
        /** @var Property $property */
        $property = $this->route('property');

        return $property;
    }
}

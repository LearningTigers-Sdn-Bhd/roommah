<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Data\Reservations\NewBookingData;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use App\Models\User;
use App\Services\Guests\IdentityNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * Validates and maps a new booking submission using section rule classes and BookingInputMapper.
 */
final class StoreBookingRequest extends FormRequest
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
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'booking_source_id.required' => __('Pick a booking source.'),
            'booking_source_id.integer' => __('This booking source is not available. Pick another.'),
            'booking_source_id.exists' => __('This booking source is not available. Pick another.'),
            'lines.*.override_total.regex' => __('Enter an amount such as 840.00.'),
            'lines.*.add_ons.*.unit_amount.regex' => __('Enter an amount such as 25.00.'),
            'lines.*.child_ages.*.required' => __('Enter the age of every child.'),
            'lines.*.child_ages.*.integer' => __('Enter the age of every child.'),
            'lines.*.child_ages.*.between' => __('A child age must be from 0 to 17.'),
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

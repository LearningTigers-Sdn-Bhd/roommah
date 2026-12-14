<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Actions\Reservations\AddOnResult;
use App\Actions\Reservations\AssignmentResult;
use App\Actions\Reservations\AttachGuestResult;
use App\Actions\Reservations\BookingResult;
use App\Actions\Reservations\ReservationResult;
use App\Services\Rates\DayUseOffers;
use App\Services\Rates\RateQuote;
use Carbon\CarbonInterface;

/**
 * Maps reservation Action refusal codes to a form field key and actionable user message.
 */
final class ReservationRefusals
{
    public const string FORM = 'form';

    /**
     * @return array<string, string>
     */
    public function errors(string $code, ?CarbonInterface $date = null, bool $canOverrideRestrictions = false): array
    {
        [$field, $message] = $this->entry($code, $date, $canOverrideRestrictions);

        return [$field => $message];
    }

    public function message(string $code, ?CarbonInterface $date = null): string
    {
        return $this->entry($code, $date, false)[1];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function entry(string $code, ?CarbonInterface $date, bool $canOverrideRestrictions): array
    {
        $day = $date?->format('d M Y') ?? '';

        return match ($code) {
            ReservationResult::REFUSAL_RESERVATION_CLOSED => [self::FORM, __('This reservation is closed, so it cannot change.')],
            ReservationResult::REFUSAL_BOOKING_SOURCE_NOT_AVAILABLE => ['booking_source_id', __('This booking source is not available. Pick another.')],
            ReservationResult::REFUSAL_COMPANY_NOT_AVAILABLE => ['company_id', __('This company is not available. Pick an active company.')],
            ReservationResult::REFUSAL_SALES_PERSON_NOT_AVAILABLE => ['sales_person_id', __('This staff member is not available. Pick an active staff member.')],
            ReservationResult::REFUSAL_MARKET_SEGMENT_NOT_AVAILABLE => ['market_segment_id', __('This market segment is not available. Pick an active segment.')],
            ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FOUND => ['whole_room_id', __('Pick a dorm of this room type.')],
            ReservationResult::REFUSAL_WHOLE_ROOM_NOT_FREE => ['whole_room_id', __('A whole dorm can be booked only when every bed is free on every night. Pick another dorm or other dates.')],
            ReservationResult::REFUSAL_ROOMS_BELOW_MIN => ['rate_plan_id', __('This rate needs more rooms in one booking. Pick another rate.')],
            ReservationResult::REFUSAL_ROOMS_ABOVE_MAX => ['rate_plan_id', __('This rate is for fewer rooms in one booking. Pick another rate.')],
            ReservationResult::REFUSAL_UNITS_REQUIRED => [self::FORM, __('Add at least one room or bed.')],
            ReservationResult::REFUSAL_BOOKER_NOT_FOUND => ['guest_id', __('The booker is not one of this property\'s guests.')],
            ReservationResult::REFUSAL_ROOM_TYPE_NOT_FOUND => ['room_type_id', __('This room type is not for sale.')],
            ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED => ['rate_plan_id', __('This rate plan is not sold for the room type.')],
            ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED_TO_COMPANY => ['rate_plan_id', __('This company cannot use this rate. Pick another rate.')],
            ReservationResult::REFUSAL_COMPANY_PLAN_CONFLICT => ['company_id', __('Units use plans only the old company can book. Change those rates first.')],
            ReservationResult::REFUSAL_CREDIT_LIMIT_EXCEEDED => ['company_id', __('This booking would take the company over its credit limit.')],
            ReservationResult::REFUSAL_CREDIT_OVERRIDE_NOT_ALLOWED => ['credit_override_reason', __('You may not book past a company credit limit.')],
            ReservationResult::REFUSAL_CREDIT_OVERRIDE_REASON_REQUIRED => ['credit_override_reason', __('Enter a reason to book past the company credit limit.')],
            ReservationResult::REFUSAL_INVALID_STAY => ['departure_date', __('Departure must be after arrival.')],
            ReservationResult::REFUSAL_ARRIVAL_IN_PAST => ['arrival_date', __('Arrival cannot be before today.')],
            ReservationResult::REFUSAL_ADULTS_REQUIRED => ['adults', __('At least one adult is required.')],
            ReservationResult::REFUSAL_CHILD_AGE_INVALID => ['child_ages', __('A child age must be from 0 to 17.')],
            ReservationResult::REFUSAL_OCCUPANCY_EXCEEDED => ['adults', __('This room type takes fewer guests.')],
            ReservationResult::REFUSAL_DISCOUNT_NOT_ALLOWED => ['discount_id', __('This discount cannot be used on rooms.')],
            ReservationResult::REFUSAL_RESTRICTED => $canOverrideRestrictions
                ? ['restriction_override_reason', __('This stay breaks a rate restriction. Enter a reason to book it anyway.')]
                : [self::FORM, __('This stay breaks a rate restriction. Ask someone who may book past restrictions.')],
            ReservationResult::REFUSAL_RESTRICTION_OVERRIDE_NOT_ALLOWED => ['restriction_override_reason', __('You may not book past rate restrictions.')],
            ReservationResult::REFUSAL_NOT_AVAILABLE => ['room_type_id', $day === '' ? __('No unit is available for these dates.') : __('No unit is available on :date.', ['date' => $day])],
            ReservationResult::REFUSAL_OVERRIDE_REASON_REQUIRED => ['override_reason', __('Enter a reason for the price override.')],
            ReservationResult::REFUSAL_PRICE_OVERRIDE_NOT_ALLOWED => ['override_total', __('You do not have permission to override reservation prices.')],
            ReservationResult::REFUSAL_AMOUNT_REQUIRED => ['override_total', __('Enter an amount of 0 or more for this day use.')],
            ReservationResult::REFUSAL_OVERRIDE_INVALID => ['override_total', __('Enter an amount such as 840.00.')],
            ReservationResult::REFUSAL_STAY_TYPE_MISMATCH,
            ReservationResult::REFUSAL_STAY_TYPES_MIXED => [self::FORM, __('A booking is all overnight or all day use. Book the other kind separately.')],
            ReservationResult::REFUSAL_OUTSIDE_SOLD_BETWEEN,
            DayUseOffers::REFUSAL_OUTSIDE_SOLD_BETWEEN => ['start_time', __('The block must start and end inside the hours this plan is sold.')],
            ReservationResult::REFUSAL_START_TIME_INVALID,
            DayUseOffers::REFUSAL_START_TIME_INVALID => ['start_time', __('Start on the hour or the half hour, and end on the same day.')],
            ReservationResult::REFUSAL_ROOM_REQUIRED => ['room_id', __('Choose a room. Day use is sold by room.')],
            RateQuote::REFUSAL_PLAN_NOT_DAY_USE => ['rate_plan_id', __('Pick a day use plan for a day use booking.')],
            RateQuote::REFUSAL_NO_HOUR_PRICE => ['hours', __('No price is set for this number of hours on this date.')],
            RateQuote::REFUSAL_HOURS_NOT_SOLD => ['hours', __('This plan does not sell that number of hours.')],
            RateQuote::REFUSAL_PLAN_NOT_NIGHTLY => ['rate_plan_id', __('This is a day use plan. It cannot be booked for nights.')],
            RateQuote::REFUSAL_PLAN_ARCHIVED => ['rate_plan_id', __('This rate plan is archived.')],
            RateQuote::REFUSAL_ROOM_TYPE_NOT_SOLD => ['room_type_id', __('This room type is not sold on this rate plan.')],
            RateQuote::REFUSAL_RATE_MISSING => [self::FORM, $day === '' ? __('No rate is set for these dates.') : __('No rate is set for :date.', ['date' => $day])],
            RateQuote::REFUSAL_CHILD_PRICE_MISSING => ['child_ages', __('No child price is set for these ages.')],
            RateQuote::REFUSAL_BEDS_REQUIRED => [self::FORM, __('At least one bed is required.')],
            AttachGuestResult::REFUSAL_GUEST_NOT_FOUND => ['guest_id', __('This guest cannot be found.')],
            AttachGuestResult::REFUSAL_ALREADY_ATTACHED => ['guest_id', __('This guest already stays in this unit.')],
            AttachGuestResult::REFUSAL_BED_UNIT_FULL => [self::FORM, __('A bed unit holds one guest.')],
            AttachGuestResult::REFUSAL_UNIT_FULL => [self::FORM, __('This unit is full. Raise its adults or children first.')],
            AddOnResult::REFUSAL_UNIT_NOT_OPEN => [self::FORM, __('This unit is closed, so it cannot change.')],
            AddOnResult::REFUSAL_CHARGE_ITEM_NOT_FOUND => ['charge_item_id', __('This charge item is not available.')],
            AddOnResult::REFUSAL_NIGHTLY_ITEM_FOR_DAY_USE => ['charge_item_id', __('A nightly item cannot be added to a day use unit.')],
            AddOnResult::REFUSAL_SERVICE_DATE_OUTSIDE_STAY => ['service_date', __('The service date must be within the stay.')],
            AddOnResult::REFUSAL_SERVICE_DATE_IN_PAST => ['service_date', __('The service date cannot be before today.')],
            AddOnResult::REFUSAL_QUANTITY_INVALID => ['quantity', __('Enter a quantity from 1 to 999.')],
            AddOnResult::REFUSAL_AMOUNT_INVALID => ['unit_amount', __('Enter an amount such as 25.00.')],
            AddOnResult::REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED => ['unit_amount', __('This item does not allow a different amount.')],
            AssignmentResult::REFUSAL_DAY_USE_UNIT => [self::FORM, __('The room of a day use unit is chosen at booking.')],
            AssignmentResult::REFUSAL_ROOM_NOT_FOUND => ['room_id', __('This room cannot be picked.')],
            AssignmentResult::REFUSAL_BED_NOT_FOUND => ['bed_id', __('This bed cannot be picked.')],
            AssignmentResult::REFUSAL_ROOM_NOT_FREE => ['room_id', $day === '' ? __('This room is not free for the stay.') : __('This room is not free on :date.', ['date' => $day])],
            AssignmentResult::REFUSAL_BED_NOT_FREE => ['bed_id', $day === '' ? __('This bed is not free for the stay.') : __('This bed is not free on :date.', ['date' => $day])],
            BookingResult::REFUSAL_BOOKER_REQUIRED => ['guest_id', __('Choose the booker.')],
            BookingResult::REFUSAL_GUEST_NAME_REQUIRED => ['full_name', __('Enter the guest\'s name or pick an existing guest.')],
            BookingResult::REFUSAL_UNIT_NOT_FOUND => [self::FORM, __('This unit is not on the booking.')],
            default => [self::FORM, __('This booking change was refused. Review the form and try again.')],
        };
    }
}

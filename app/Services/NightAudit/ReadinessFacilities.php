<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Actions\NightAudit\RecordAuditException;
use App\Data\NightAudit\ReadinessEntry;
use App\Data\NightAudit\ReadinessGroup;
use App\Enums\NightAudit\AuditCheck;
use App\Enums\NightAudit\AuditExceptionType;
use App\Models\NightAudit\NightAuditException;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Facility bookings an earlier audit could not post, one group per reservation. Event bookings have no reservation, so
 * they stay on their audit's result.
 */
final readonly class ReadinessFacilities
{
    public function __construct(private AuditExceptionAdvice $advice) {}

    /**
     * Event bookings an earlier audit could not post. They have no reservation, so they are listed apart.
     *
     * @return list<array{exception_id: int, event_id: int, event: string, detail: string}>
     */
    public function events(Property $property, CarbonImmutable $day): array
    {
        return array_values($this->open($property, $day)
            ->whereHas('facilityBooking', static fn ($bookings) => $bookings->where('property_id', $property->id)->whereNotNull('event_id'))
            ->with(['facilityBooking:id,event_id,facility_id,booking_date', 'facilityBooking.facility:id,name', 'facilityBooking.event:id,name'])
            ->orderBy('id')->get(['id', 'facility_booking_id', 'message'])
            ->map(fn (NightAuditException $exception): array => [
                'exception_id' => $exception->id,
                'event_id' => (int) $exception->facilityBooking->event_id,
                'event' => (string) $exception->facilityBooking->event?->name,
                'detail' => $exception->facilityBooking->facility->name.' · '.$exception->facilityBooking->booking_date->format('j M').' · '.$this->advice->message(RecordAuditException::safeCode($exception->message)),
            ])->all());
    }

    /**
     * @param  list<string>  $open
     * @return list<ReadinessGroup>
     */
    public function groups(Property $property, CarbonImmutable $day, array $open): array
    {
        $exceptions = $this->open($property, $day)
            ->whereHas('facilityBooking', static fn ($bookings) => $bookings->where('property_id', $property->id)->whereNotNull('reservation_id'))
            ->with(['facilityBooking:id,reservation_id,facility_id,booking_date', 'facilityBooking.facility:id,name', 'audit:id,business_date_id', 'audit.businessDate:id,date'])
            ->orderBy('id')
            ->get(['id', 'night_audit_id', 'facility_booking_id', 'message']);

        $entries = [];
        foreach ($exceptions as $exception) {
            $booking = $exception->facilityBooking;
            $code = RecordAuditException::safeCode($exception->message);
            $entries[(int) $booking->reservation_id][] = new ReadinessEntry(
                label: __('Facility booking'),
                detail: $booking->facility->name.' · '.$booking->booking_date->format('j M').' · '.$this->advice->message($code),
                allowed_actions: [...$open, 'dismiss'],
                exception_id: $exception->id,
                audit_date: $exception->audit->businessDate->date->toDateString(),
                exception_code: $code,
                facility_booking_id: $booking->id,
            );
        }

        $groups = [];
        foreach ($entries as $reservationId => $items) {
            $detail = count($items) === 1 ? $items[0]->detail : __(':count issues', ['count' => count($items)]);
            $groups[] = new ReadinessGroup(AuditCheck::CarriedException, $reservationId, $detail, $items, count($items) === 1 ? $items[0]->allowed_actions : $open);
        }

        return $groups;
    }

    /** @return Builder<NightAuditException> */
    private function open(Property $property, CarbonImmutable $day): Builder
    {
        return NightAuditException::query()
            ->where('night_audit_exceptions.property_id', $property->id)
            ->open()
            ->where('type', AuditExceptionType::Facility->value)
            ->whereHas('audit.businessDate', static fn ($dates) => $dates->where('date', '<', $day->toDateString()));
    }
}

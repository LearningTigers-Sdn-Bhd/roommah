<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Actions\Availability\ClaimInventory;
use App\Actions\FrontDesk\AutoAssignBookedUnit;
use App\Actions\Reservations\AddUnit;
use App\Actions\Reservations\AttachGuest;
use App\Actions\Reservations\SyncRoutingRules;
use App\Data\Reservations\NewUnitData;
use App\Enums\Rooms\SellUnit;
use App\Exceptions\ActionRefused;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\OtaChannel;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Channels\ChannelRevisionMapper;
use App\Services\Channels\ChannelRevisionRefused;
use Illuminate\Support\Collection;

/**
 * Creates a new Reservation from a channel booking revision under room-type inventory locks
 * while keeping standard direct-reservation paths free of channel exceptions.
 */
final class CreateChannelReservation
{
    public function __construct(
        private ClaimInventory $claimInventory,
        private PrepareChannelReservation $prepareReservation,
        private AddUnit $addUnit,
        private AttachGuest $attachGuest,
        private AutoAssignBookedUnit $autoAssignBookedUnit,
        private SyncRoutingRules $syncRoutingRules,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<NewUnitData>  $lines
     *
     * @throws ChannelRevisionRefused
     */
    public function __invoke(
        User $actor,
        ChannelProperty $channelProperty,
        array $payload,
        array $lines,
        OtaChannel $channel,
        string $otaName,
        string $channelName,
        ChannelRevisionMapper $mapper,
    ): Reservation {
        $property = $channelProperty->property;
        $claims = array_map(static fn (NewUnitData $line): array => [
            'room_type_id' => $line->roomTypeId,
            'arrival' => $line->arrivalDate,
            'departure' => $line->departureDate,
            'units' => max(1, $line->beds),
        ], $lines);

        try {
            /** @var Reservation $reservation */
            $reservation = $this->claimInventory->claimMany($property->id, $claims, function (Collection $roomTypes) use (
                $actor,
                $channelProperty,
                $property,
                $payload,
                $lines,
                $channel,
                $otaName,
                $channelName,
                $mapper,
            ): Reservation {
                $reservation = ($this->prepareReservation)($actor, $channelProperty, $payload, $channel, $otaName, $channelName, $mapper);
                $roomCount = count(array_filter(
                    $lines,
                    static fn (NewUnitData $line): bool => $roomTypes->get($line->roomTypeId)?->sell_unit === SellUnit::Room,
                ));

                foreach ($lines as $index => $line) {
                    $result = ($this->addUnit)($actor, $reservation, $line, $index, $roomCount, inventoryAlreadyLocked: true, fromChannel: true);

                    if ($result->isRefused()) {
                        throw new ChannelRevisionRefused(__('Roommah refused the booking (:code).', ['code' => $result->refusal]));
                    }
                }

                $reservation->loadMissing('booker', 'bookingSource');

                foreach ($reservation->units()->orderBy('id')->get() as $unit) {
                    if ($reservation->booker !== null) {
                        ($this->attachGuest)($actor, $unit, $reservation->booker);
                    }

                    ($this->autoAssignBookedUnit)($actor, $unit);
                }

                ($this->syncRoutingRules)($reservation);

                activity()
                    ->performedOn($reservation)
                    ->causedBy($actor)
                    ->event('reservation.created')
                    ->withProperties([
                        'property_id' => $property->id,
                        'reference' => $reservation->reference,
                        'booking_source_id' => $reservation->booking_source_id,
                        'booking_source' => $reservation->bookingSource?->name,
                        'units' => $reservation->units()->count(),
                        'has_notes' => $reservation->notes !== null,
                    ])
                    ->tap(static function (Activity $activity) use ($property): void {
                        $activity->property_id = $property->id;
                    })
                    ->log('Reservation created');

                return $reservation;
            }, allowOverCapacity: true);
        } catch (ActionRefused $refused) {
            throw new ChannelRevisionRefused(__('Roommah refused the booking (:code).', ['code' => $refused->errorCode]));
        }

        return $reservation;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Enums\Owners\OwnerNightState;

/**
 * What an owner's rooms hold in a range of dates: which owned nights are booked, which are blocked, and the dates each
 * room is owned. Dates are `Y-m-d` strings.
 */
final readonly class OwnerRangeFacts
{
    /**
     * @param  array<int, array<string, string|null>>  $booked  Room ID, then date, then the night's amount when asked for.
     * @param  array<int, array<string, OwnerNightState>>  $blocked  Room ID, then date.
     * @param  array<int, list<array{from: string, to: string|null}>>  $windows  Ownership dates per room.
     */
    public function __construct(
        public array $booked,
        public array $blocked,
        public array $windows,
    ) {}

    public function owned(int $roomId, string $date): bool
    {
        foreach ($this->windows[$roomId] ?? [] as $window) {
            if ($window['from'] <= $date && ($window['to'] === null || $date <= $window['to'])) {
                return true;
            }
        }

        return false;
    }

    public function state(int $roomId, string $date): OwnerNightState
    {
        return match (true) {
            ! $this->owned($roomId, $date) => OwnerNightState::NotOwned,
            array_key_exists($date, $this->booked[$roomId] ?? []) => OwnerNightState::Booked,
            default => $this->blocked[$roomId][$date] ?? OwnerNightState::Free,
        };
    }
}

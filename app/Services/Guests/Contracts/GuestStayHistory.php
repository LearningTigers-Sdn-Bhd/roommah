<?php

declare(strict_types=1);

namespace App\Services\Guests\Contracts;

use App\Models\Guests\Guest;
use Illuminate\Pagination\LengthAwarePaginator;

interface GuestStayHistory
{
    /**
     * @return LengthAwarePaginator<array-key, array{
     *     id: int, reference: string, roomType: string, arrivalDate: string, departureDate: string,
     *     status: string, statusLabel: string,
     * }>
     */
    public function paginate(Guest $guest): LengthAwarePaginator;
}

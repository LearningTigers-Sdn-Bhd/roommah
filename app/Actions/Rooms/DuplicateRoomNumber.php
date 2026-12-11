<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use Illuminate\Database\QueryException;

/**
 * A racing write that loses the active number index answers like the form does.
 * So does one whose group was deleted meanwhile. The only unique index on rooms allows one active number per property.
 */
final class DuplicateRoomNumber
{
    public static function from(QueryException $exception): QueryException|ActionRefused
    {
        if ($exception->getCode() === '23503') {
            return ActionRefused::because(
                __('The room type or group was just removed. Reload the page and try again.'),
                'room_reference_gone',
            );
        }

        if ($exception->getCode() !== '23505') {
            return $exception;
        }

        return ActionRefused::because(
            __('Another active room already uses this number. Use a different number.'),
            'room_number_taken',
        );
    }
}

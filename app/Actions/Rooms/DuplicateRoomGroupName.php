<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use Illuminate\Database\QueryException;

/**
 * A racing create or rename that loses the unique index answers like the form does.
 */
final class DuplicateRoomGroupName
{
    public static function from(QueryException $exception): ActionRefused|QueryException
    {
        if ($exception->getCode() !== '23505') {
            return $exception;
        }

        return ActionRefused::because(
            __('Another room group already uses this name. Use a different name.'),
            'room_group_name_taken',
        );
    }
}

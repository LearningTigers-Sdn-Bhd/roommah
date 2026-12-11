<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Exceptions\ActionRefused;
use Illuminate\Database\QueryException;

/**
 * A racing write that loses the active label index answers like the form does.
 */
final class DuplicateBedLabel
{
    public static function from(QueryException $exception): QueryException|ActionRefused
    {
        if ($exception->getCode() !== '23505') {
            return $exception;
        }

        return ActionRefused::because(
            __('Another active bed in this room already uses this label. Use a different label.'),
            'bed_label_taken',
        );
    }
}

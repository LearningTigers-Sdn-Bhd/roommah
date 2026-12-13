<?php

declare(strict_types=1);

namespace App\Enums\GuestRequests;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum GuestRequestRefusal: string
{
    case InvalidTransition = 'invalid_transition';
    case StayNotInHouse = 'stay_not_in_house';
    case RoomMismatch = 'room_mismatch';
    case ResolvedOnClosedDate = 'resolved_on_closed_date';
    case NoteRequired = 'note_required';
    case NoOpenDate = 'no_open_date';
    case NoTarget = 'no_target';
    case AssigneeNotAllowed = 'assignee_not_allowed';

    public function message(): string
    {
        return match ($this) {
            self::InvalidTransition => __('This request cannot move to that status.'),
            self::StayNotInHouse => __('A housekeeping or maintenance request requires a checked-in stay.'),
            self::RoomMismatch => __('That room does not belong to the selected stay.'),
            self::ResolvedOnClosedDate => __('This request was resolved on a closed business date. Open a new request instead.'),
            self::NoteRequired => __('Provide a reason when cancelling a request.'),
            self::NoOpenDate => __('Open a business date before resolving this request.'),
            self::NoTarget => __('Select a stay or a room for the request.'),
            self::AssigneeNotAllowed => __('That staff member cannot be assigned to requests at this property.'),
        };
    }
}

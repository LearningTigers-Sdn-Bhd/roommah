<?php

declare(strict_types=1);

namespace App\Enums\Housekeeping;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum HousekeepingRefusal: string
{
    case RemarkTooLong = 'remark_too_long';
    case OutOfService = 'out_of_service';
    case InvalidTransition = 'invalid_transition';
    case InspectionRequired = 'inspection_required';
    case CleaningInProgress = 'cleaning_in_progress';
    case NoOpenCleaning = 'no_open_cleaning';
    case InvalidCleaningTimes = 'invalid_cleaning_times';
    case OverlappingCleaning = 'overlapping_cleaning';
    case InactiveHousekeeper = 'inactive_housekeeper';
    case ForeignHousekeeper = 'foreign_housekeeper';

    public function message(): string
    {
        return match ($this) {
            self::RemarkTooLong => __('The combined note exceeds 500 characters. Shorten it and try again.'),
            self::OutOfService => __('This room or bed is blocked and cannot be updated.'),
            self::InvalidTransition => __('That housekeeping status change is not allowed.'),
            self::InspectionRequired => __('You do not have permission to mark rooms or beds as inspected.'),
            self::CleaningInProgress => __('Cleaning is already in progress for this room.'),
            self::NoOpenCleaning => __('There is no open cleaning session for this room.'),
            self::InvalidCleaningTimes => __('Cleaning finish time must be at or after the start time.'),
            self::OverlappingCleaning => __('Those cleaning times overlap another cleaning session for this room.'),
            self::InactiveHousekeeper => __('Inactive staff members cannot be assigned to housekeeping.'),
            self::ForeignHousekeeper => __('Only staff members of this property can be assigned.'),
        };
    }
}

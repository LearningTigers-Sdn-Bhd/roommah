<?php

declare(strict_types=1);

namespace App\Enums\Channels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The problems that show as alerts on the admin Channels tab: the webhook events Roommah uses and the failures it
 * finds itself (a structure sync, a rate error, an OTA collected payment that could not be posted).
 */
#[TypeScript]
enum ChannelAlertEvent: string
{
    case NonAckedBooking = 'non_acked_booking';
    case BookingUnmappedRoom = 'booking_unmapped_room';
    case BookingUnmappedRate = 'booking_unmapped_rate';
    case SyncError = 'sync_error';
    case RateError = 'rate_error';
    case StructureSyncFailed = 'structure_sync_failed';
    case RemovalBlocked = 'removal_blocked';
    case OtaPaymentNotPosted = 'ota_payment_not_posted';
    case BookingNotSaved = 'booking_not_saved';

    public function label(): string
    {
        return match ($this) {
            self::NonAckedBooking => __('Not acknowledged booking'),
            self::BookingUnmappedRoom => __('Unmapped room'),
            self::BookingUnmappedRate => __('Unmapped rate'),
            self::SyncError => __('Sync error'),
            self::RateError => __('Rate error'),
            self::StructureSyncFailed => __('Structure sync failed'),
            self::RemovalBlocked => __('Removal blocked'),
            self::OtaPaymentNotPosted => __('OTA payment not posted'),
            self::BookingNotSaved => __('Booking not saved'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::NonAckedBooking => 'warning',
            self::RemovalBlocked, self::OtaPaymentNotPosted => 'warning',
            default => 'danger',
        };
    }
}

declare namespace App.Enums.Reservations {
    export type ArrivalImportOutcome =
        | 'past_in_house'
        | 'past_checked_out'
        | 'booking'
        | 'already_imported'
        | 'skipped'
        | 'blocked_dependency';
    export type BillingMode = 'master_pays' | 'master_pays_all' | 'each_pays';
    export type BookingSourceIcon =
        | 'phone'
        | 'message-circle'
        | 'mail'
        | 'globe'
        | 'users'
        | 'handshake'
        | 'briefcase-business'
        | 'building-2'
        | 'footprints'
        | 'ticket'
        | 'megaphone'
        | 'star';
    export type BookingSourceType =
        | 'direct'
        | 'ota'
        | 'company'
        | 'walk_in'
        | 'booking_engine';
    export type BookingSummaryTitle =
        | 'proforma_invoice'
        | 'booking_summary'
        | 'reservation_summary';
    export type BuiltinReservationView =
        | 'all'
        | 'arrivals'
        | 'departures'
        | 'in_house'
        | 'diet';
    export type CollectedTaxesPayer = 'company' | 'guest';
    export type ConfirmationLetterTitle =
        | 'confirmation_letter'
        | 'booking_confirmation'
        | 'reservation_confirmation';
    export type GuestEmailKey = 'booking_confirmation' | 'booking_summary';
    export type RemarkKind = 'housekeeping' | 'dietary' | 'package' | 'payment';
    export type ReservationStatus =
        | 'confirmed'
        | 'in_house'
        | 'completed'
        | 'cancelled';
    export type ReservationViewRule =
        | 'all'
        | 'arrivals'
        | 'departures'
        | 'in_house';
    export type StayType = 'overnight' | 'day_use';
    export type SwatchColor =
        | 'gray'
        | 'red'
        | 'orange'
        | 'amber'
        | 'green'
        | 'teal'
        | 'blue'
        | 'indigo'
        | 'violet'
        | 'pink';
    export type TaxWaiverReason = 'paid_elsewhere' | 'guest_receipt';
    export type UnitStatus =
        | 'confirmed'
        | 'checked_in'
        | 'checked_out'
        | 'cancelled'
        | 'no_show';
}

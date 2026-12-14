<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportColumn;
use App\Enums\Reports\ColumnAlign;

/**
 * The columns the reports over reservation units share. Each report lists the ones it shows, in its own order, so the
 * keys never drift between Arrivals, Departures, In-house and Checked out.
 */
final class UnitColumns
{
    public static function reservation(): ReportColumn
    {
        return new ReportColumn('reservation', __('Reservation no.'), ColumnAlign::Left);
    }

    public static function guest(): ReportColumn
    {
        return new ReportColumn('guest', __('Guest'), ColumnAlign::Left);
    }

    public static function phone(): ReportColumn
    {
        return new ReportColumn('phone', __('Phone'), ColumnAlign::Left, defaultVisible: false);
    }

    public static function arrival(): ReportColumn
    {
        return new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left);
    }

    public static function arrivalTime(bool $visible = true): ReportColumn
    {
        return new ReportColumn('arrival_time', __('Arrival time'), ColumnAlign::Left, defaultVisible: $visible);
    }

    public static function departure(): ReportColumn
    {
        return new ReportColumn('departure', __('Departure'), ColumnAlign::Left);
    }

    public static function departureTime(bool $visible = true): ReportColumn
    {
        return new ReportColumn('departure_time', __('Departure time'), ColumnAlign::Left, defaultVisible: $visible);
    }

    public static function checkedOutAt(): ReportColumn
    {
        return new ReportColumn('checked_out_at', __('Checked out'), ColumnAlign::Left);
    }

    public static function nights(): ReportColumn
    {
        return new ReportColumn('nights', __('Nights'), ColumnAlign::Right);
    }

    public static function unit(bool $visible = true): ReportColumn
    {
        return new ReportColumn('unit', __('Room type / room'), ColumnAlign::Left, defaultVisible: $visible);
    }

    public static function roomType(): ReportColumn
    {
        return new ReportColumn('room_type', __('Room type'), ColumnAlign::Left, defaultVisible: false);
    }

    public static function room(): ReportColumn
    {
        return new ReportColumn('room', __('Room'), ColumnAlign::Left, defaultVisible: false);
    }

    public static function guests(bool $visible = true): ReportColumn
    {
        return new ReportColumn('guests', __('Adults / children'), ColumnAlign::Right, defaultVisible: $visible);
    }

    public static function adults(): ReportColumn
    {
        return new ReportColumn('adults', __('Adults'), ColumnAlign::Right, defaultVisible: false);
    }

    public static function children(): ReportColumn
    {
        return new ReportColumn('children', __('Children'), ColumnAlign::Right, defaultVisible: false);
    }

    public static function company(bool $visible = false): ReportColumn
    {
        return new ReportColumn('company', __('Company'), ColumnAlign::Left, defaultVisible: $visible);
    }

    public static function status(): ReportColumn
    {
        return new ReportColumn('status', __('Status'), ColumnAlign::Left);
    }

    public static function ratePlan(): ReportColumn
    {
        return new ReportColumn('rate_plan', __('Rate plan'), ColumnAlign::Left, defaultVisible: false);
    }

    public static function source(): ReportColumn
    {
        return new ReportColumn('source', __('Booking source'), ColumnAlign::Left, defaultVisible: false);
    }

    public static function marketSegment(): ReportColumn
    {
        return new ReportColumn('market_segment', __('Market segment'), ColumnAlign::Left, defaultVisible: false);
    }

    public static function salesPerson(): ReportColumn
    {
        return new ReportColumn('sales_person', __('Sales person'), ColumnAlign::Left, defaultVisible: false);
    }

    public static function bookedBy(): ReportColumn
    {
        return new ReportColumn('booked_by', __('Booked by'), ColumnAlign::Left, defaultVisible: false);
    }

    public static function housekeepingRemarks(): ReportColumn
    {
        return new ReportColumn('housekeeping_remarks', __('Housekeeping remarks'), ColumnAlign::Left, defaultVisible: false);
    }

    public static function dietaryRemarks(): ReportColumn
    {
        return new ReportColumn('dietary_remarks', __('Dietary remarks'), ColumnAlign::Left, defaultVisible: false);
    }

    public static function rate(): ReportColumn
    {
        return new ReportColumn('rate', __('Rate'), ColumnAlign::Right, defaultVisible: false, money: true);
    }

    public static function total(bool $visible = true): ReportColumn
    {
        return new ReportColumn('total', __('Total'), ColumnAlign::Right, defaultVisible: $visible, money: true);
    }

    public static function paid(bool $visible = true): ReportColumn
    {
        return new ReportColumn('paid', __('Paid'), ColumnAlign::Right, defaultVisible: $visible, money: true);
    }

    public static function billed(): ReportColumn
    {
        return new ReportColumn('billed', __('Billed to company'), ColumnAlign::Right, defaultVisible: false, money: true);
    }

    public static function balance(bool $visible = true): ReportColumn
    {
        return new ReportColumn('balance', __('Balance'), ColumnAlign::Right, defaultVisible: $visible, money: true);
    }
}

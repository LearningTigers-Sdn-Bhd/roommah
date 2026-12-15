<?php

declare(strict_types=1);

namespace App\Enums\Reports;

/**
 * The reports in the registry. The value is the URL slug (`/p/{code}/reports/arrivals`); label, category and columns
 * live in the report definition class, so this enum stays a plain list of keys. See docs/phases/14-reports.md.
 */
enum ReportKey: string
{
    case Arrivals = 'arrivals';
    case Departures = 'departures';
    case InHouse = 'in-house';
    case CheckedOut = 'checked-out';
    case HouseStatus = 'house-status';
    case Revenue = 'revenue';
    case DailyRevenue = 'daily-revenue';
    case DailyCharges = 'daily-charges';
    case Tax = 'tax';
    case Payments = 'payments';
    case FolioLedger = 'folio-ledger';
    case OutstandingBalance = 'outstanding-balance';
    case DepositLiability = 'deposit-liability';
    case PoliceReport = 'police-report';
    case NonNationalGuests = 'non-national-guests';
    case TourismTaxByUnit = 'tourism-tax-by-unit';
    case Occupancy = 'occupancy';
    case HistoryForecast = 'history-forecast';
    case OnTheBooks = 'on-the-books';
    case BookingChanges = 'booking-changes';
    case BookingPerformance = 'booking-performance';
    case OccupancyByRoomType = 'occupancy-by-room-type';
    case NightAuditHistory = 'night-audit-history';
    case HousekeepingItems = 'housekeeping-items';
    case HousekeepingLog = 'housekeeping-log';
    case CashUp = 'cash-up';
    case MealCounts = 'meal-summary';
    case BoatManifest = 'boat-manifest';
    case TransferManifest = 'transfer-manifest';
    case FacilityBookings = 'facility-bookings';

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_map(static fn (self $key): string => $key->value, self::cases());
    }
}

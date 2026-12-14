<?php

declare(strict_types=1);

namespace App\Enums\Staff;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PermissionEnum: string
{
    case SettingsManage = 'settings.manage';
    case StaffView = 'staff.view';
    case StaffManage = 'staff.manage';
    case RolesManage = 'roles.manage';
    case RoomsView = 'rooms.view';
    case RoomsManage = 'rooms.manage';
    case RoomsBlock = 'rooms.block';
    case RatesView = 'rates.view';
    case RatesManage = 'rates.manage';
    case RatesOverrideRestrictions = 'rates.override-restrictions';
    case GuestsView = 'guests.view';
    case GuestsManage = 'guests.manage';
    case GuestsBlacklist = 'guests.blacklist';
    case GuestsViewDocuments = 'guests.view-documents';
    case GuestsMerge = 'guests.merge';
    case GuestsAnonymize = 'guests.anonymize';
    case ReservationsView = 'reservations.view';
    case ReservationsManage = 'reservations.manage';
    case ReservationsChangePrice = 'reservations.change-price';
    case FacilitiesBook = 'facilities.book';
    case EventsView = 'events.view';
    case EventsManage = 'events.manage';
    case FolioPostCharge = 'folio.post-charge';
    case FolioReverse = 'folio.reverse';
    case FolioTransfer = 'folio.transfer';
    case FolioDiscount = 'folio.discount';
    case FolioDiscountOpen = 'folio.discount-open';
    case FolioClose = 'folio.close';
    case FolioReopen = 'folio.reopen';
    case FolioPrintVoucher = 'folio.print-voucher';
    case FolioManual = 'folio.manual';
    case FolioViewManualEntries = 'folio.view-manual-entries';
    case FolioWaiveTax = 'folio.waive-tax';
    case PaymentRecord = 'payment.record';
    case PaymentRefund = 'payment.refund';
    case PaymentRefundOtherMethod = 'payment.refund-other-method';
    case FrontDeskView = 'front-desk.view';
    case FrontDeskCheckIn = 'front-desk.check-in';
    case FrontDeskCheckOut = 'front-desk.check-out';
    case FrontDeskCheckInWithoutCard = 'front-desk.check-in-without-card';
    case FrontDeskWaiveFees = 'front-desk.waive-fees';
    case FrontDeskUndoCheckIn = 'front-desk.undo-check-in';
    case FrontDeskUndoCheckOut = 'front-desk.undo-check-out';
    case RegistrationCardManageTerms = 'registration-card.manage-terms';
    case RegistrationCardSign = 'registration-card.sign';
    case RegistrationCardSendLink = 'registration-card.send-link';
    case RegistrationCardVoid = 'registration-card.void';
    case HousekeepingView = 'housekeeping.view';
    case HousekeepingUpdate = 'housekeeping.update';
    case HousekeepingInspect = 'housekeeping.inspect';
    case HousekeepingEditTimes = 'housekeeping.edit-times';
    case GuestRequestsView = 'guest-requests.view';
    case GuestRequestsManage = 'guest-requests.manage';
    case GuestRequestsResolve = 'guest-requests.resolve';
    case NightAuditRun = 'night-audit.run';
    case NightAuditForce = 'night-audit.force';
    case NightAuditReceiveReport = 'night-audit.receive-report';
    case ReportsView = 'reports.view';
    case ChannelView = 'channel.view';
    case ChannelManage = 'channel.manage';
    case BookingWebsiteManage = 'booking-website.manage';
    case BookingWebsitePublish = 'booking-website.publish';
    case BookingWebsiteApi = 'booking-website.api';
    case BookingWebsitePaymentMode = 'booking-website.payment-mode';
    case PayoutsView = 'payouts.view';
    case EInvoiceView = 'einvoice.view';
    case EInvoiceManage = 'einvoice.manage';
    case OwnerStatementsView = 'owner_statements.view';
    case OwnerStatementsManage = 'owner_statements.manage';
    case CompanyView = 'company.view';
    case CompanyManage = 'company.manage';
    case CompanyCreditOverride = 'company.credit-override';
    case CityLedgerInvoice = 'city-ledger.invoice';
    case CityLedgerCreditNote = 'city-ledger.credit-note';
    case CityLedgerPayment = 'city-ledger.payment';
    case CityLedgerAllocate = 'city-ledger.allocate';
    case PaymentProofReview = 'payment-proof.review';

    public function label(): string
    {
        return match ($this) {
            self::SettingsManage => __('Manage property settings'),
            self::StaffView => __('View staff'),
            self::StaffManage => __('Manage staff'),
            self::RolesManage => __('Manage roles'),
            self::RoomsView => __('View rooms and room types'),
            self::RoomsManage => __('Manage rooms and room types'),
            self::RoomsBlock => __('Block rooms and beds'),
            self::RatesView => __('View rate calendar'),
            self::RatesManage => __('Manage daily rates and restrictions'),
            self::RatesOverrideRestrictions => __('Book past rate restrictions'),
            self::GuestsView => __('View guests'),
            self::GuestsManage => __('Manage guests'),
            self::GuestsBlacklist => __('Blacklist guests'),
            self::GuestsViewDocuments => __('View and manage guest identity documents'),
            self::GuestsMerge => __('Merge duplicate guests'),
            self::GuestsAnonymize => __('Archive guests'),
            self::ReservationsView => __('View reservations'),
            self::ReservationsManage => __('Create and edit reservations'),
            self::ReservationsChangePrice => __('Change reservation prices'),
            self::FacilitiesBook => __('Book facilities and assign activity crew'),
            self::EventsView => __('View events'),
            self::EventsManage => __('Create and edit events'),
            self::FolioPostCharge => __('Post charges to folios'),
            self::FolioReverse => __('Reverse folio lines'),
            self::FolioTransfer => __('Transfer folio lines and manage routing'),
            self::FolioDiscount => __('Apply and remove folio discounts'),
            self::FolioDiscountOpen => __('Apply discounts with an entered amount'),
            self::FolioClose => __('Close folios'),
            self::FolioReopen => __('Reopen closed folios'),
            self::FolioPrintVoucher => __('Print folio vouchers and invoices'),
            self::FolioManual => __('Use the Manual Folio Editor'),
            self::FolioViewManualEntries => __('See which folio lines were entered manually'),
            self::FolioWaiveTax => __('Waive taxes paid elsewhere'),
            self::PaymentRecord => __('Record payments and download receipts'),
            self::PaymentRefund => __('Refund payments'),
            self::PaymentRefundOtherMethod => __('Refund to a method other than the payment\'s own'),
            self::FrontDeskView => __('View stay timeline, room board, and front desk dashboard'),
            self::FrontDeskCheckIn => __('Check guests in'),
            self::FrontDeskCheckOut => __('Check guests out'),
            self::FrontDeskCheckInWithoutCard => __('Check in without a signed registration card'),
            self::FrontDeskWaiveFees => __('Waive cancellation, no-show, early departure, and late check-out fees'),
            self::FrontDeskUndoCheckIn => __('Undo check-ins'),
            self::FrontDeskUndoCheckOut => __('Undo check-outs'),
            self::RegistrationCardManageTerms => __('Manage registration terms'),
            self::RegistrationCardSign => __('Prepare and sign registration cards'),
            self::RegistrationCardSendLink => __('Send registration card links'),
            self::RegistrationCardVoid => __('Void registration cards'),
            self::HousekeepingView => __('View housekeeping board and print sheets'),
            self::HousekeepingUpdate => __('Update room and bed housekeeping statuses'),
            self::HousekeepingInspect => __('Mark rooms and beds as inspected'),
            self::HousekeepingEditTimes => __('Edit cleaning times and assignments'),
            self::GuestRequestsView => __('View guest requests and resolution metrics'),
            self::GuestRequestsManage => __('Create, assign, cancel, and reopen guest requests'),
            self::GuestRequestsResolve => __('Start and resolve guest requests'),
            self::NightAuditRun => __('Run night audit and resolve audit exceptions'),
            self::NightAuditForce => __('Force night audit past readiness blockers'),
            self::NightAuditReceiveReport => __('Receive night audit reports'),
            self::ReportsView => __('View performance metrics and reports'),
            self::ChannelView => __('View channels and their status'),
            self::ChannelManage => __('Manage channels and their mappings'),
            self::BookingWebsiteManage => __('Set up the booking website, except the API token'),
            self::BookingWebsitePublish => __('Publish or unpublish the booking website'),
            self::BookingWebsiteApi => __('Manage the booking API token and return addresses'),
            self::BookingWebsitePaymentMode => __('Switch booking payments between Test and Live'),
            self::PayoutsView => __('View property payouts and commissions'),
            self::EInvoiceView => __('View e-invoices and their status'),
            self::EInvoiceManage => __('Send, cancel and credit e-invoices, and edit the MyInvois settings'),
            self::OwnerStatementsView => __('View owner statements and property costs'),
            self::OwnerStatementsManage => __('Issue owner statements, record owner payments and manage property costs'),
            self::CompanyView => __('View companies and their city ledger accounts'),
            self::CompanyManage => __('Create, edit, suspend and reactivate companies'),
            self::CompanyCreditOverride => __('Book past a company credit limit, with a reason'),
            self::CityLedgerInvoice => __('Settle folios to the city ledger and void invoices'),
            self::CityLedgerCreditNote => __('Issue and void city ledger credit notes'),
            self::CityLedgerPayment => __('Record and void city ledger payments'),
            self::CityLedgerAllocate => __('Allocate city ledger payments and reverse allocations'),
            self::PaymentProofReview => __('Check, accept and reject company payment slips'),
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::SettingsManage,
            self::RegistrationCardManageTerms,
            self::StaffView,
            self::StaffManage,
            self::RolesManage,
            self::RoomsView,
            self::RoomsManage,
            self::RoomsBlock => __('Setup'),
            self::RatesView,
            self::RatesManage,
            self::RatesOverrideRestrictions => __('Rates'),
            self::GuestsView,
            self::GuestsManage,
            self::GuestsBlacklist,
            self::GuestsViewDocuments,
            self::GuestsMerge,
            self::GuestsAnonymize => __('Guests'),
            self::ReservationsView,
            self::ReservationsManage,
            self::ReservationsChangePrice,
            self::FacilitiesBook,
            self::EventsView,
            self::EventsManage => __('Reservations'),
            self::FolioPostCharge,
            self::FolioReverse,
            self::FolioTransfer,
            self::FolioDiscount,
            self::FolioDiscountOpen,
            self::FolioClose,
            self::FolioReopen,
            self::FolioPrintVoucher,
            self::FolioManual,
            self::FolioViewManualEntries,
            self::FolioWaiveTax,
            self::PaymentRecord,
            self::PaymentRefund,
            self::PaymentRefundOtherMethod => __('Folio and payments'),
            self::FrontDeskView,
            self::FrontDeskCheckIn,
            self::FrontDeskCheckOut,
            self::FrontDeskCheckInWithoutCard,
            self::FrontDeskWaiveFees,
            self::FrontDeskUndoCheckIn,
            self::FrontDeskUndoCheckOut,
            self::RegistrationCardSign,
            self::RegistrationCardSendLink,
            self::RegistrationCardVoid => __('Front desk'),
            self::HousekeepingView,
            self::HousekeepingUpdate,
            self::HousekeepingInspect,
            self::HousekeepingEditTimes => __('Housekeeping'),
            self::GuestRequestsView,
            self::GuestRequestsManage,
            self::GuestRequestsResolve => __('Guest requests'),
            self::NightAuditRun,
            self::NightAuditForce,
            self::NightAuditReceiveReport => __('Night audit'),
            self::ChannelView, self::ChannelManage => __('Channels'),
            self::ReportsView => __('Reports'),
            self::BookingWebsiteManage,
            self::BookingWebsitePublish,
            self::BookingWebsiteApi,
            self::BookingWebsitePaymentMode => __('Booking website'),
            self::PayoutsView,
            self::EInvoiceView,
            self::EInvoiceManage,
            self::OwnerStatementsView,
            self::OwnerStatementsManage => __('Finance'),
            self::CompanyView,
            self::CompanyManage,
            self::CompanyCreditOverride,
            self::CityLedgerInvoice,
            self::CityLedgerCreditNote,
            self::CityLedgerPayment,
            self::CityLedgerAllocate,
            self::PaymentProofReview => __('City ledger'),
        };
    }
}

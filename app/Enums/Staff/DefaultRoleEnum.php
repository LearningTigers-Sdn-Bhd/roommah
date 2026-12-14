<?php

declare(strict_types=1);

namespace App\Enums\Staff;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum DefaultRoleEnum: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case FrontDesk = 'front_desk';
    case Housekeeping = 'housekeeping';
    case Finance = 'finance';

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Manager => __('Manager'),
            self::FrontDesk => __('Front desk'),
            self::Housekeeping => __('Housekeeping'),
            self::Finance => __('Finance'),
        };
    }

    /**
     * @return list<PermissionEnum>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => PermissionEnum::cases(),
            self::Manager => [
                PermissionEnum::SettingsManage,
                PermissionEnum::StaffView,
                PermissionEnum::StaffManage,
                PermissionEnum::RoomsView,
                PermissionEnum::RoomsManage,
                PermissionEnum::RoomsBlock,
                PermissionEnum::RatesView,
                PermissionEnum::RatesManage,
                PermissionEnum::RatesOverrideRestrictions,
                PermissionEnum::GuestsView,
                PermissionEnum::GuestsManage,
                PermissionEnum::GuestsBlacklist,
                PermissionEnum::GuestsViewDocuments,
                PermissionEnum::GuestsMerge,
                PermissionEnum::ReservationsView,
                PermissionEnum::ReservationsManage,
                PermissionEnum::ReservationsChangePrice,
                PermissionEnum::FacilitiesBook,
                PermissionEnum::EventsView,
                PermissionEnum::EventsManage,
                PermissionEnum::FolioPostCharge,
                PermissionEnum::FolioReverse,
                PermissionEnum::FolioTransfer,
                PermissionEnum::FolioDiscount,
                PermissionEnum::FolioDiscountOpen,
                PermissionEnum::FolioClose,
                PermissionEnum::FolioReopen,
                PermissionEnum::FolioPrintVoucher,
                PermissionEnum::FolioWaiveTax,
                PermissionEnum::FolioManual,
                PermissionEnum::FolioViewManualEntries,
                PermissionEnum::PaymentRecord,
                PermissionEnum::PaymentRefund,
                PermissionEnum::PaymentRefundOtherMethod,
                PermissionEnum::FrontDeskView,
                PermissionEnum::FrontDeskCheckIn,
                PermissionEnum::FrontDeskCheckOut,
                PermissionEnum::FrontDeskCheckInWithoutCard,
                PermissionEnum::FrontDeskWaiveFees,
                PermissionEnum::FrontDeskUndoCheckIn,
                PermissionEnum::FrontDeskUndoCheckOut,
                PermissionEnum::RegistrationCardManageTerms,
                PermissionEnum::RegistrationCardSign,
                PermissionEnum::RegistrationCardSendLink,
                PermissionEnum::RegistrationCardVoid,
                PermissionEnum::HousekeepingView,
                PermissionEnum::HousekeepingUpdate,
                PermissionEnum::HousekeepingInspect,
                PermissionEnum::HousekeepingEditTimes,
                PermissionEnum::GuestRequestsView,
                PermissionEnum::GuestRequestsManage,
                PermissionEnum::GuestRequestsResolve,
                PermissionEnum::NightAuditRun,
                PermissionEnum::NightAuditForce,
                PermissionEnum::NightAuditReceiveReport,
                PermissionEnum::ReportsView,
                PermissionEnum::ChannelView,
                PermissionEnum::EInvoiceView,
                PermissionEnum::EInvoiceManage,
                PermissionEnum::OwnerStatementsView,
                PermissionEnum::OwnerStatementsManage,
                PermissionEnum::CompanyView,
                PermissionEnum::CompanyManage,
                PermissionEnum::CompanyCreditOverride,
                PermissionEnum::CityLedgerInvoice,
                PermissionEnum::CityLedgerCreditNote,
                PermissionEnum::CityLedgerPayment,
                PermissionEnum::CityLedgerAllocate,
                PermissionEnum::PaymentProofReview,
            ],
            self::FrontDesk => [
                PermissionEnum::RoomsBlock,
                PermissionEnum::RatesView,
                PermissionEnum::GuestsView,
                PermissionEnum::GuestsManage,
                PermissionEnum::GuestsViewDocuments,
                PermissionEnum::ReservationsView,
                PermissionEnum::ReservationsManage,
                PermissionEnum::FacilitiesBook,
                PermissionEnum::EventsView,
                PermissionEnum::EventsManage,
                PermissionEnum::FolioPostCharge,
                PermissionEnum::FolioDiscount,
                PermissionEnum::FolioClose,
                PermissionEnum::FolioPrintVoucher,
                PermissionEnum::FolioWaiveTax,
                PermissionEnum::PaymentRecord,
                PermissionEnum::PaymentRefund,
                PermissionEnum::FrontDeskView,
                PermissionEnum::FrontDeskCheckIn,
                PermissionEnum::FrontDeskCheckOut,
                PermissionEnum::RegistrationCardSign,
                PermissionEnum::RegistrationCardSendLink,
                PermissionEnum::HousekeepingView,
                PermissionEnum::HousekeepingUpdate,
                PermissionEnum::HousekeepingInspect,
                PermissionEnum::HousekeepingEditTimes,
                PermissionEnum::GuestRequestsView,
                PermissionEnum::GuestRequestsManage,
                PermissionEnum::GuestRequestsResolve,
                PermissionEnum::CompanyView,
            ],
            self::Housekeeping => [
                PermissionEnum::RatesView,
                PermissionEnum::HousekeepingView,
                PermissionEnum::HousekeepingUpdate,
                PermissionEnum::GuestRequestsView,
                PermissionEnum::GuestRequestsResolve,
            ],
            self::Finance => [
                PermissionEnum::RatesView,
                PermissionEnum::GuestsView,
                PermissionEnum::ReservationsView,
                PermissionEnum::ReservationsChangePrice,
                PermissionEnum::FolioPostCharge,
                PermissionEnum::FolioReverse,
                PermissionEnum::FolioTransfer,
                PermissionEnum::FolioDiscount,
                PermissionEnum::FolioDiscountOpen,
                PermissionEnum::FolioClose,
                PermissionEnum::FolioReopen,
                PermissionEnum::FolioPrintVoucher,
                PermissionEnum::FolioWaiveTax,
                PermissionEnum::FolioViewManualEntries,
                PermissionEnum::PaymentRecord,
                PermissionEnum::PaymentRefund,
                PermissionEnum::PaymentRefundOtherMethod,
                PermissionEnum::ReportsView,
                PermissionEnum::EInvoiceView,
                PermissionEnum::EInvoiceManage,
                PermissionEnum::OwnerStatementsView,
                PermissionEnum::OwnerStatementsManage,
                PermissionEnum::CompanyView,
                PermissionEnum::CompanyManage,
                PermissionEnum::CityLedgerInvoice,
                PermissionEnum::CityLedgerCreditNote,
                PermissionEnum::CityLedgerPayment,
                PermissionEnum::CityLedgerAllocate,
                PermissionEnum::PaymentProofReview,
            ],
        };
    }
}

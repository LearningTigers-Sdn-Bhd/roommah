<?php

declare(strict_types=1);

namespace App\Services\Events;

use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Staff\PermissionEnum;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\Discount;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Folio\Contracts\CityLedgerSettlement;
use App\Services\Payments\AvailablePaymentMethod;
use App\Services\Reservations\FolioStatementLines;
use App\Services\Reservations\FolioStatementRows;

final readonly class EventStatement
{
    public function __construct(
        private FolioStatementLines $lines,
        private FolioStatementRows $rows,
        private CurrentBusinessDate $date,
        private AvailablePaymentMethod $methods,
        private CityLedgerSettlement $settlement,
    ) {}

    /** @return array<string, mixed> */
    public function forFolio(Property $property, Folio $folio, User $user): array
    {
        $open = $folio->status === FolioStatus::Open;
        $can = static fn (PermissionEnum $permission): bool => $user->can($permission->value);
        $loaded = $this->lines->forFolio($folio);
        $invoice = $can(PermissionEnum::CityLedgerInvoice);

        return [
            'rows' => $this->rows->posted(
                $loaded['lines'], $loaded['payments'], $loaded['sourceUnits'], $loaded['parentsElsewhere'], $loaded['parentUnits'],
                $open && $can(PermissionEnum::FolioReverse) ? ['reverse'] : [], [], [],
                [
                    'canEdit' => false,
                    'canRemoveDiscount' => $open && $can(PermissionEnum::FolioDiscount),
                    'canRefund' => $open && $can(PermissionEnum::PaymentRefund),
                    'canDownloadReceipt' => $can(PermissionEnum::PaymentRecord),
                    'canPrintVoucher' => $can(PermissionEnum::FolioPrintVoucher),
                    'businessDate' => $this->date->date($property)?->toDateString(),
                ],
            ),
            'invoiceNumber' => $folio->invoice_number,
            'canSettle' => $invoice && $open && $this->settlement->canSettle($folio),
            'hasArInvoice' => $invoice && $this->settlement->invoiceId($folio) !== null,
            'paymentMethods' => $open && ($can(PermissionEnum::PaymentRecord) || $can(PermissionEnum::PaymentRefund)) ? $this->methods->optionsFor($property) : [],
            'paymentPurposes' => PaymentPurpose::options(),
            'chargeItems' => $open && $can(PermissionEnum::FolioPostCharge) ? ChargeItem::query()->whereBelongsTo($property)->where('active', true)
                ->orderBy('name')->get(['id', 'name', 'default_amount', 'allow_override'])->toArray() : [],
            'discounts' => $open && $can(PermissionEnum::FolioDiscount) ? Discount::query()->whereBelongsTo($property)->where('active', true)
                ->orderBy('name')->get(['id', 'name', 'value', 'type', 'scope', 'allow_override'])->toArray() : [],
        ];
    }
}

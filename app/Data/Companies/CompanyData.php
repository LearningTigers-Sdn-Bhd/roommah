<?php

declare(strict_types=1);

namespace App\Data\Companies;

use App\Models\Companies\Company;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CompanyData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $type,
        public string $typeLabel,
        public ?string $market,
        public ?string $marketLabel,
        public ?string $contactEmail,
        public ?string $contactPhone,
        public ?string $brn,
        public ?string $tin,
        public ?string $sstRegistrationNumber,
        public ?string $billingAddressLine1,
        public ?string $billingAddressLine2,
        public ?string $billingCity,
        public ?string $billingStateCode,
        public ?string $billingPostalCode,
        public ?string $billingCountryCode,
        public ?string $creditLimit,
        public ?int $paymentTermsDays,
        public bool $directBillEnabled,
        public bool $paysCollectedTaxes,
        public bool $paymentScheduleEnabled,
        public ?int $agentDepositPercent,
        public ?int $agentDepositHours,
        public ?int $agentFullPaymentDays,
        public ?int $portalCancelCutoffDays,
        public bool $profileManagedByCompany,
        public string $status,
        public string $statusLabel,
        public ?string $portalEmail,
    ) {}

    public static function fromCompany(Company $company, ?string $portalEmail = null): self
    {
        return new self(
            id: $company->id,
            name: $company->name,
            type: $company->type->value,
            typeLabel: $company->type->label(),
            market: $company->market?->value,
            marketLabel: $company->market?->label(),
            contactEmail: $company->contact_email,
            contactPhone: $company->contact_phone,
            brn: $company->brn,
            tin: $company->tin,
            sstRegistrationNumber: $company->sst_registration_number,
            billingAddressLine1: $company->billing_address_line1,
            billingAddressLine2: $company->billing_address_line2,
            billingCity: $company->billing_city,
            billingStateCode: $company->billing_state_code,
            billingPostalCode: $company->billing_postal_code,
            billingCountryCode: $company->billing_country_code,
            creditLimit: $company->credit_limit,
            paymentTermsDays: $company->payment_terms_days,
            directBillEnabled: $company->direct_bill_enabled,
            paysCollectedTaxes: $company->pays_collected_taxes,
            paymentScheduleEnabled: $company->payment_schedule_enabled,
            agentDepositPercent: $company->agent_deposit_percent,
            agentDepositHours: $company->agent_deposit_hours,
            agentFullPaymentDays: $company->agent_full_payment_days,
            portalCancelCutoffDays: $company->portal_cancel_cutoff_days,
            profileManagedByCompany: $company->profile_managed_by_company,
            status: $company->status->value,
            statusLabel: $company->status->label(),
            portalEmail: $portalEmail,
        );
    }
}

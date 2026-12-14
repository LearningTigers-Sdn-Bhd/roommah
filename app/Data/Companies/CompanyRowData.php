<?php

declare(strict_types=1);

namespace App\Data\Companies;

use App\Models\Companies\Company;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CompanyRowData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $type,
        public string $typeLabel,
        public ?string $marketLabel,
        public ?string $creditLimit,
        public ?int $paymentTermsDays,
        public bool $directBillEnabled,
        public string $status,
        public string $statusLabel,
        public bool $overLimit,
    ) {}

    public static function fromCompany(Company $company, bool $overLimit = false): self
    {
        return new self(
            id: $company->id,
            name: $company->name,
            type: $company->type->value,
            typeLabel: $company->type->label(),
            marketLabel: $company->market?->label(),
            creditLimit: $company->credit_limit,
            paymentTermsDays: $company->payment_terms_days,
            directBillEnabled: $company->direct_bill_enabled,
            status: $company->status->value,
            statusLabel: $company->status->label(),
            overLimit: $overLimit,
        );
    }
}

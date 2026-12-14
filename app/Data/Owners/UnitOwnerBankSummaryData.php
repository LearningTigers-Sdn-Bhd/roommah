<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Models\Owners\UnitOwnerBankAccount;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Bank details with the account number masked. The full number never leaves the server in a listing.
 */
#[TypeScript]
final class UnitOwnerBankSummaryData extends Data
{
    public function __construct(
        public string $bankName,
        public string $accountName,
        public string $accountNumberMasked,
        public ?string $swiftCode,
    ) {}

    public static function fromAccount(UnitOwnerBankAccount $account): self
    {
        return new self($account->bank_name, $account->account_name, $account->masked(), $account->swift_code);
    }
}

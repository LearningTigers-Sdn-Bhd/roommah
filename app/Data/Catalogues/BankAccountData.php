<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Models\Catalogues\PropertyBankAccount;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class BankAccountData extends Data
{
    public function __construct(
        public int $id,
        public string $bank_name,
        public string $account_name,
        public string $account_number,
        public ?string $swift_code,
        public int $position,
        public bool $active,
    ) {}

    public static function fromModel(PropertyBankAccount $account): self
    {
        return new self(
            id: $account->id,
            bank_name: $account->bank_name,
            account_name: $account->account_name,
            account_number: $account->account_number,
            swift_code: $account->swift_code,
            position: $account->position,
            active: $account->active,
        );
    }
}

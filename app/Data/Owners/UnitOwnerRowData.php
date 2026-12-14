<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Enums\Guests\Gender;
use App\Enums\Owners\UnitOwnerKind;
use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One owner in the staff directory. Identity numbers are shown because staff with settings access already keep them.
 */
#[TypeScript]
final class UnitOwnerRowData extends Data
{
    /**
     * @param  list<UnitOwnerUnitData>  $units
     */
    public function __construct(
        public int $id,
        public UnitOwnerKind $kind,
        public string $name,
        public ?string $identityNumber,
        public ?Gender $gender,
        public ?string $phone,
        public ?string $email,
        public ?string $address,
        public ?string $registrationNumber,
        public ?string $picName,
        public ?string $picIdentityNumber,
        public ?Gender $picGender,
        public ?string $picPhone,
        public ?string $picEmail,
        public ?string $notes,
        public ?string $loginEmail,
        public ?UnitOwnerLinkStatus $loginStatus,
        public bool $canResend,
        public ?UnitOwnerBankSummaryData $bank,
        public array $units,
    ) {}

    public static function fromOwner(UnitOwner $owner): self
    {
        $link = $owner->openLink;

        return new self(
            id: $owner->id,
            kind: $owner->kind,
            name: $owner->name,
            identityNumber: $owner->identity_number,
            gender: $owner->gender,
            phone: $owner->phone,
            email: $owner->email,
            address: $owner->address,
            registrationNumber: $owner->registration_number,
            picName: $owner->pic_name,
            picIdentityNumber: $owner->pic_identity_number,
            picGender: $owner->pic_gender,
            picPhone: $owner->pic_phone,
            picEmail: $owner->pic_email,
            notes: $owner->notes,
            loginEmail: $link?->email,
            loginStatus: $link?->status,
            canResend: $link?->status === UnitOwnerLinkStatus::Pending,
            bank: $owner->bankAccount ? UnitOwnerBankSummaryData::fromAccount($owner->bankAccount) : null,
            units: array_values($owner->contracts
                ->map(static fn (RoomOwnerContract $contract): UnitOwnerUnitData => UnitOwnerUnitData::fromContract($contract))
                ->all()),
        );
    }
}

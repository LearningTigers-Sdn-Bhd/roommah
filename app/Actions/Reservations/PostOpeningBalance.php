<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostingResult;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\FirstBusinessDate;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Posts a signed one-amount opening balance on a unit's own folio (creating it if needed).
 * No tax line is created; posting_date is the locked open business date, service_date is go-live.
 */
final class PostOpeningBalance
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private FirstBusinessDate $firstBusinessDate,
        private FolioRouter $folioRouter,
        private CreateFolio $createFolio,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(User $actor, ReservationUnit $unit, string $amount, ?string $legacyNumber = null): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $unit->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        $normalized = self::normalize($amount);

        if ($normalized === null) {
            return PostingResult::refused(PostingResult::REFUSAL_AMOUNT_INVALID);
        }

        return DB::transaction(function () use ($actor, $unit, $normalized, $legacyNumber): PostingResult {
            $locked = ReservationUnit::query()
                ->where('property_id', $unit->property_id)
                ->with(['property', 'reservation'])
                ->lockForUpdate()
                ->findOrFail($unit->id);

            $propertyId = $locked->property_id;
            $businessDate = $this->openBusinessDate->lockForProperty($propertyId);
            $goLive = $this->firstBusinessDate->date($locked->property);

            if ($businessDate === null || $goLive === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $code = self::code($propertyId);

            if ($code === null) {
                return PostingResult::refused(PostingResult::REFUSAL_MISSING_TRANSACTION_CODE, 'Configure the Opening balance system transaction code first.');
            }

            if (BigDecimal::of($normalized)->isZero()) {
                return PostingResult::posted([]);
            }

            $folio = $this->folioRouter->unitFolio($locked) ?? ($this->createFolio)($locked->reservation, $locked);
            $folio = Folio::query()->where('property_id', $propertyId)->lockForUpdate()->findOrFail($folio->id);

            if ($folio->status !== FolioStatus::Open) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            if (self::liveLine($folio, $code) !== null) {
                return PostingResult::refused(PostingResult::REFUSAL_OPENING_BALANCE_EXISTS);
            }

            $trimmedLegacy = trim((string) $legacyNumber);
            $folio->forceFill(['legacy_number' => $trimmedLegacy === '' ? null : $trimmedLegacy])->save();
            $serviceDate = $goLive->lte($businessDate) ? $goLive->toDateString() : $businessDate->toDateString();
            $line = self::write($actor, $folio, $code, $normalized, $businessDate->toDateString(), $serviceDate, (string) Str::uuid());

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('folio.opening_balance_posted')
                ->withProperties([
                    'property_id' => $propertyId,
                    'folio_id' => $folio->id,
                    'folio_line_id' => $line->id,
                    'posting_group' => $line->posting_group,
                    'amount' => $line->amount,
                    'legacy_number' => $folio->legacy_number,
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Opening balance posted');

            return PostingResult::posted([$line]);
        });
    }

    public static function write(
        User $actor,
        Folio $folio,
        TransactionCode $code,
        string $amount,
        string $postingDate,
        string $serviceDate,
        string $postingGroup,
    ): FolioLine {
        $count = FolioLine::query()
            ->where('property_id', $folio->property_id)
            ->where('folio_id', $folio->id)
            ->where('transaction_code_id', $code->id)
            ->whereNull('reversal_of_id')
            ->count();

        $line = new FolioLine([
            'transaction_code_id' => $code->id,
            'kind' => $code->kind,
            'description' => self::description($folio->legacy_number),
            'quantity' => 1,
            'unit_amount' => $amount,
            'amount' => $amount,
        ]);
        $line->property_id = $folio->property_id;
        $line->folio_id = $folio->id;
        $line->posting_group = $postingGroup;
        $line->posting_date = CarbonImmutable::parse($postingDate);
        $line->service_date = CarbonImmutable::parse($serviceDate);
        $line->idempotency_key = 'opening:'.$folio->id.':'.($count + 1);
        $line->user_id = $actor->id;
        $line->save();

        return $line->refresh();
    }

    public static function normalize(string $amount): ?string
    {
        $clean = str_replace([',', ' '], '', trim($amount));

        return preg_match('/\A-?\d{1,10}(\.\d{1,2})?\z/', $clean) === 1
            ? (string) BigDecimal::of($clean)->toScale(2)
            : null;
    }

    public static function description(?string $legacyNumber): string
    {
        $number = trim((string) $legacyNumber);

        return $number === '' ? __('Opening balance') : __('Opening balance · old folio :number', ['number' => $number]);
    }

    public static function code(int $propertyId): ?TransactionCode
    {
        return TransactionCode::query()
            ->where('property_id', $propertyId)
            ->where('system_key', SystemTransactionCode::OpeningBalance->value)
            ->first();
    }

    public static function liveLine(Folio $folio, TransactionCode $code): ?FolioLine
    {
        return FolioLine::query()
            ->where('property_id', $folio->property_id)
            ->where('folio_id', $folio->id)
            ->where('transaction_code_id', $code->id)
            ->whereNull('reversal_of_id')
            ->whereDoesntHave('reversal')
            ->orderBy('id')
            ->first();
    }
}

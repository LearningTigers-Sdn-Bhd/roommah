<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moves credit from one Open folio to other owing Open folios of the same reservation.
 * Closes SEC-14: uses property-scoped exact keys + posting_group and verifies group ownership on replay.
 */
final class MoveFolioCredit
{
    public const string KEY_PREFIX = 'credit-move:';

    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private StaffProperties $staffProperties,
    ) {}

    /**
     * @param  list<array{folio_id: int, amount: string}>  $moves
     */
    public function __invoke(User $actor, Folio $source, array $moves, ?string $note, string $key): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $source->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        if ($moves === []) {
            return PostingResult::refused(PostingResult::REFUSAL_CREDIT_MOVE_EMPTY);
        }

        return DB::transaction(function () use ($actor, $source, $moves, $note, $key): PostingResult {
            $propertyId = $source->property_id;
            $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

            if ($businessDate === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $targetIds = array_map(static fn (array $m): int => $m['folio_id'], $moves);
            $allIds = array_values(array_unique([$source->id, ...$targetIds]));
            sort($allIds);

            $folios = Folio::query()
                ->where('property_id', $propertyId)
                ->whereIn('id', $allIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // SEC-14: property-scoped replay lookup using exact candidate keys and group ownership check.
            $candidateKeys = [];

            foreach ($targetIds as $targetId) {
                $candidateKeys[] = self::KEY_PREFIX.$key.':'.$targetId.':out';
                $candidateKeys[] = self::KEY_PREFIX.$key.':'.$targetId.':in';
            }

            $existing = FolioLine::query()
                ->where('property_id', $propertyId)
                ->whereIn('idempotency_key', $candidateKeys)
                ->orderBy('id')
                ->get();

            if ($existing->isNotEmpty()) {
                $group = $existing->first()->posting_group;
                $groupLines = FolioLine::query()
                    ->where('property_id', $propertyId)
                    ->where('posting_group', $group)
                    ->orderBy('id')
                    ->get();

                $ownedByScope = $groupLines->every(static fn (FolioLine $l): bool => in_array($l->folio_id, $allIds, true));

                return $ownedByScope
                    ? PostingResult::replayed(array_values($groupLines->all()))
                    : PostingResult::refused(PostingResult::REFUSAL_TRANSFER_INVALID);
            }

            if (in_array($source->id, $targetIds, true) || count(array_unique($targetIds)) !== count($targetIds)) {
                return PostingResult::refused(PostingResult::REFUSAL_TRANSFER_INVALID);
            }

            $locked = $folios->get($source->id);

            if (! $locked instanceof Folio
                || $folios->count() !== count($targetIds) + 1
                || $folios->contains(static fn (Folio $f): bool => $f->reservation_id !== $locked->reservation_id)) {
                return PostingResult::refused(PostingResult::REFUSAL_DIFFERENT_RESERVATION);
            }

            if ($folios->contains(static fn (Folio $f): bool => $f->status !== FolioStatus::Open)) {
                return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            $amounts = [];

            foreach ($moves as $move) {
                $clean = trim($move['amount']);

                if (preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $clean) !== 1 || ! BigDecimal::of($clean)->isPositive()) {
                    return PostingResult::refused(PostingResult::REFUSAL_CREDIT_MOVE_AMOUNT_INVALID);
                }

                $amounts[$move['folio_id']] = BigDecimal::of($clean)->toScale(2);
            }

            $balances = FolioLine::query()
                ->where('property_id', $propertyId)
                ->whereIn('folio_id', $folios->modelKeys())
                ->groupBy('folio_id')
                ->selectRaw('folio_id, SUM(amount)::numeric(14,2) AS balance')
                ->pluck('balance', 'folio_id');

            $balanceOf = static fn (int $folioId): BigDecimal => BigDecimal::of((string) ($balances[$folioId] ?? '0'));
            $total = array_reduce($amounts, static fn (BigDecimal $sum, BigDecimal $a): BigDecimal => $sum->plus($a), BigDecimal::zero());

            if ($total->isGreaterThan($balanceOf($locked->id)->negated())) {
                return PostingResult::refused(PostingResult::REFUSAL_CREDIT_MOVE_ABOVE_CREDIT);
            }

            foreach ($amounts as $folioId => $amount) {
                if ($amount->isGreaterThan($balanceOf($folioId))) {
                    return PostingResult::refused(PostingResult::REFUSAL_CREDIT_MOVE_ABOVE_OWED);
                }
            }

            $code = TransactionCode::query()
                ->where('property_id', $propertyId)
                ->where('system_key', SystemTransactionCode::FolioTransfer->value)
                ->first();

            if ($code === null) {
                return PostingResult::refused(PostingResult::REFUSAL_MISSING_TRANSACTION_CODE, 'Configure the Credit transfer system transaction code before moving credit.');
            }

            $date = $businessDate->toDateString();
            $postingGroup = (string) Str::uuid();
            $sourceLabel = $this->folioLabel($locked);
            $lines = [];

            foreach ($amounts as $folioId => $amount) {
                /** @var Folio $target */
                $target = $folios->get($folioId);
                $transferGroup = (string) Str::uuid();
                $prefix = self::KEY_PREFIX.$key.':'.$folioId;
                $lines[] = $this->writeLine($actor, $locked, $code, __('Credit moved to :folio', ['folio' => $this->folioLabel($target)]), (string) $amount, $date, $postingGroup, $transferGroup, $prefix.':out', $note);
                $lines[] = $this->writeLine($actor, $target, $code, __('Credit from :folio', ['folio' => $sourceLabel]), (string) $amount->negated(), $date, $postingGroup, $transferGroup, $prefix.':in', $note);
            }

            activity()
                ->performedOn($locked->loadMissing('reservation')->reservation)
                ->causedBy($actor)
                ->event('folio.credit_moved')
                ->withProperties([
                    'property_id' => $propertyId,
                    'folio_id' => $locked->id,
                    'posting_group' => $postingGroup,
                    'moves' => array_map(static fn (int $fId, BigDecimal $a): array => ['folio_id' => $fId, 'amount' => (string) $a], array_keys($amounts), array_values($amounts)),
                    'amount' => (string) $total->toScale(2),
                    'note' => filled($note) ? trim((string) $note) : null,
                    'posting_date' => $date,
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Folio credit moved');

            return PostingResult::posted($lines);
        });
    }

    private function folioLabel(Folio $folio): string
    {
        return match ($folio->type) {
            FolioType::Master => __('Master'),
            FolioType::Unit => __('Unit folio :number', ['number' => $folio->number]),
            FolioType::ThirdParty => __('Third party :number', ['number' => $folio->number]),
        };
    }

    private function writeLine(
        User $actor,
        Folio $folio,
        TransactionCode $code,
        string $description,
        string $amount,
        string $date,
        string $postingGroup,
        string $transferGroup,
        string $key,
        ?string $note,
    ): FolioLine {
        $line = new FolioLine([
            'transaction_code_id' => $code->id,
            'kind' => TransactionKind::Payment,
            'description' => $description,
            'notes' => filled($note) ? trim((string) $note) : null,
            'quantity' => 1,
            'unit_amount' => $amount,
            'amount' => $amount,
        ]);
        $line->property_id = $folio->property_id;
        $line->folio_id = $folio->id;
        $line->posting_group = $postingGroup;
        $line->posting_date = CarbonImmutable::parse($date);
        $line->service_date = CarbonImmutable::parse($date);
        $line->transfer_group_id = $transferGroup;
        $line->idempotency_key = $key;
        $line->user_id = $actor->id;
        $line->save();

        return $line->refresh();
    }
}

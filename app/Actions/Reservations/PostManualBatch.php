<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Folio\ManualBatchResult;
use App\Actions\Folio\PostCharge;
use App\Actions\Folio\PostingResult;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\RefundPayment;
use App\Data\Folio\NewChargeData;
use App\Data\Payments\NewPaymentData;
use App\Data\Reservations\ManualRowData;
use App\Enums\Folio\FolioType;
use App\Enums\Folio\ManualRowType;
use App\Enums\Payments\PaymentPurpose;
use App\Exceptions\ActionRefused;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioManualBatch;
use App\Models\Payments\Payment;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Reservations\ManualFolioPreview;
use App\Services\Staff\StaffProperties;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PostManualBatch
{
    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private ManualFolioPreview $preview,
        private PostCharge $postCharge,
        private RecordPayment $recordPayment,
        private RefundPayment $refundPayment,
        private StaffProperties $staffProperties,
    ) {}

    /**
     * @param  list<ManualRowData>  $rows
     */
    public function __invoke(
        User $actor,
        Reservation $reservation,
        Folio $folio,
        string $reason,
        array $rows,
        string $idempotencyKey,
        ?string $expectedFingerprint = null,
    ): ManualBatchResult {
        if (! $this->staffProperties->mayWorkAt($actor, $reservation->property_id)) {
            return ManualBatchResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        if ($folio->property_id !== $reservation->property_id || $folio->reservation_id !== $reservation->id) {
            return ManualBatchResult::refused(PostingResult::REFUSAL_DIFFERENT_RESERVATION);
        }

        if (trim($reason) === '') {
            return ManualBatchResult::refused(ManualBatchResult::REFUSAL_REASON_REQUIRED);
        }

        if ($rows === []) {
            return ManualBatchResult::refused(ManualBatchResult::REFUSAL_NOTHING_TO_POST);
        }

        if (count($rows) > ManualBatchResult::MAX_ROWS) {
            return ManualBatchResult::refused(ManualBatchResult::REFUSAL_TOO_MANY_ROWS);
        }

        if (count(array_unique(array_column($rows, 'key'))) !== count($rows)) {
            return ManualBatchResult::refused('duplicate_row_key', message: 'Each draft row must have a different key.');
        }

        try {
            return DB::transaction(fn (): ManualBatchResult => $this->postBatch($actor, $reservation, $folio, $reason, $rows, $idempotencyKey, $expectedFingerprint));
        } catch (ActionRefused $refused) {
            $parts = explode('|', $refused->errorCode, 3);

            return ManualBatchResult::refused(
                refusal: $parts[0],
                rowKey: ($parts[1] ?? '') !== '' ? $parts[1] : null,
                rowType: ($parts[2] ?? '') !== '' ? ManualRowType::tryFrom($parts[2]) : null,
                message: $refused->getMessage() !== '' ? $refused->getMessage() : null,
            );
        }
    }

    /**
     * @param  list<ManualRowData>  $rows
     */
    private function postBatch(
        User $actor,
        Reservation $reservation,
        Folio $folio,
        string $reason,
        array $rows,
        string $idempotencyKey,
        ?string $expectedFingerprint,
    ): ManualBatchResult {
        $propertyId = $reservation->property_id;
        [$folios, $businessDate] = $this->lockPostingScope($reservation, $folio, $rows);

        $existing = FolioManualBatch::query()
            ->where('property_id', $propertyId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing->folio_id === $folio->id
                ? ManualBatchResult::replayed($existing)
                : ManualBatchResult::refused(PostingResult::REFUSAL_DIFFERENT_RESERVATION);
        }

        if ($expectedFingerprint !== null) {
            $currentPreview = $this->preview->preview($reservation->property, $reservation, $folio, $rows, $businessDate);

            if (! hash_equals($currentPreview['fingerprint'], $expectedFingerprint)) {
                return ManualBatchResult::refused(ManualBatchResult::REFUSAL_STALE_PREVIEW);
            }
        }

        $batch = new FolioManualBatch([
            'reason' => trim($reason),
            'idempotency_key' => $idempotencyKey,
        ]);
        $batch->property_id = $propertyId;
        $batch->folio_id = $folio->id;
        $batch->user_id = $actor->id;
        $batch->save();

        foreach ($rows as $row) {
            $this->postRow($actor, $reservation, $folios, $batch, $row);
        }

        activity()
            ->performedOn($reservation)
            ->causedBy($actor)
            ->event('folio.manual_batch_posted')
            ->withProperties([
                'property_id' => $propertyId,
                'folio_id' => $folio->id,
                'manual_batch_id' => $batch->id,
                'reason' => $batch->reason,
                'lines' => count($rows),
                'posting_date' => $businessDate->toDateString(),
            ])
            ->tap(static function (Activity $activity) use ($propertyId): void {
                $activity->property_id = $propertyId;
            })
            ->log('Manual entries posted to folio');

        return ManualBatchResult::posted($batch);
    }

    /**
     * @param  list<ManualRowData>  $rows
     * @return array{Collection<int, Folio>, CarbonImmutable}
     */
    private function lockPostingScope(Reservation $reservation, Folio $folio, array $rows): array
    {
        $propertyId = $reservation->property_id;
        $charges = collect($rows)->where('type', ManualRowType::Charge);
        $unitIds = Folio::query()->where('property_id', $propertyId)->where('reservation_id', $reservation->id)
            ->where('type', FolioType::Unit)->whereIn('id', $charges->pluck('folioId'))
            ->pluck('reservation_unit_id')->merge($charges->pluck('unitId'))->filter()->unique();

        ReservationUnit::query()->where('property_id', $propertyId)->where('reservation_id', $reservation->id)
            ->whereIn('id', $unitIds)->orderBy('id')->lockForUpdate()->get(['id']);

        $date = $this->openBusinessDate->lockForProperty($propertyId);

        if ($date === null) {
            throw ActionRefused::because('', PostingResult::REFUSAL_NO_BUSINESS_DATE);
        }

        $paymentIds = array_values(array_filter(array_map(
            static fn (ManualRowData $r): ?int => $r->type === ManualRowType::Refund ? $r->paymentId : null,
            $rows,
        )));
        $paymentFolioIds = $paymentIds === [] ? [] : Payment::query()
            ->where('property_id', $propertyId)
            ->whereIn('id', $paymentIds)
            ->pluck('folio_id')->all();

        $ids = array_unique([$folio->id, ...array_column($rows, 'folioId'), ...$paymentFolioIds]);

        $locked = Folio::query()
            ->where('property_id', $propertyId)
            ->where('reservation_id', $reservation->id)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($locked->count() !== count($ids)) {
            throw ActionRefused::because('Every folio must belong to the reservation.', PostingResult::REFUSAL_DIFFERENT_RESERVATION);
        }

        return [$locked, $date];
    }

    /**
     * @param  Collection<int, Folio>  $folios
     */
    private function postRow(User $actor, Reservation $reservation, Collection $folios, FolioManualBatch $batch, ManualRowData $row): void
    {
        $key = 'batch.'.$batch->id.'.'.hash('sha256', $row->key);
        /** @var Folio $target */
        $target = $folios->get($row->folioId);

        if ($row->type === ManualRowType::Charge) {
            $unitId = $target->type === FolioType::Unit ? $target->reservation_unit_id : $row->unitId;

            if ($unitId === null) {
                throw ActionRefused::because('', ManualBatchResult::REFUSAL_UNIT_REQUIRED.'|'.$row->key.'|'.$row->type->value);
            }

            $unit = ReservationUnit::query()
                ->where('property_id', $reservation->property_id)
                ->where('reservation_id', $reservation->id)
                ->find($unitId);

            if ($unit === null) {
                throw ActionRefused::because('', PostingResult::REFUSAL_UNIT_NOT_POSTABLE.'|'.$row->key.'|'.$row->type->value);
            }

            $result = ($this->postCharge)($actor, $unit, new NewChargeData(
                chargeItemId: $row->chargeItemId,
                transactionCodeId: null,
                description: $row->description,
                quantity: $row->quantity,
                unitAmount: $row->amount,
                idempotencyKey: 'manual:'.$key,
                folioId: $target->id,
                serviceDate: $row->serviceDate,
                taxIds: $row->taxIds,
                notes: $row->notes,
                manualBatchId: $batch->id,
            ));

            if ($result->isRefused()) {
                throw ActionRefused::because($result->message ?? '', $result->refusal.'|'.$row->key.'|'.$row->type->value);
            }

            return;
        }

        if ($row->type === ManualRowType::Payment) {
            $result = ($this->recordPayment)($actor, $reservation, $target, null, new NewPaymentData(
                paymentMethodId: (int) $row->paymentMethodId,
                purpose: $row->purpose ?? PaymentPurpose::Settlement,
                amount: $row->amount,
                reference: $row->reference,
                idempotencyKey: $key,
                serviceDate: $row->serviceDate,
                notes: $row->notes,
                allowOtaCollected: true,
                manualBatchId: $batch->id,
            ));

            if ($result->isRefused()) {
                throw ActionRefused::because($result->message ?? '', $result->refusal.'|'.$row->key.'|'.$row->type->value);
            }

            return;
        }

        $payment = Payment::query()
            ->where('property_id', $reservation->property_id)
            ->find($row->paymentId);

        if ($payment === null || $payment->folio_id !== $target->id) {
            throw ActionRefused::because('', 'not_refundable|'.$row->key.'|'.$row->type->value);
        }

        $result = ($this->refundPayment)(
            actor: $actor,
            payment: $payment,
            amount: $row->amount,
            reference: $row->reference,
            idempotencyKey: $key,
            serviceDate: $row->serviceDate,
            notes: $row->notes,
            manualBatchId: $batch->id,
        );

        if ($result->isRefused()) {
            throw ActionRefused::because($result->message ?? '', $result->refusal.'|'.$row->key.'|'.$row->type->value);
        }
    }
}

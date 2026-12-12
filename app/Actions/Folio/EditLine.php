<?php

declare(strict_types=1);

namespace App\Actions\Folio;

use App\Data\Folio\EditLineData;
use App\Enums\Folio\FolioStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioManualBatch;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Folio\EditLinePreview;
use App\Services\Folio\LineTaxes;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EditLine
{
    public function __construct(
        private OpenBusinessDate $dates,
        private EditLinePreview $preview,
        private LineTaxes $taxes,
        private ReverseLine $reverse,
        private PostFolioCharge $post,
        private StaffProperties $staff,
    ) {}

    public function __invoke(User $actor, FolioLine $line, EditLineData $edit, string $reason, string $key): PostingResult
    {
        if (! $this->staff->mayWorkAt($actor, $line->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        if (trim($reason) === '' || mb_strlen($reason) > 500) {
            return PostingResult::refused('edit_invalid', 'Enter a correction reason up to 500 characters.');
        }

        if (! Str::isUuid($key)) {
            return PostingResult::refused(PostingResult::REFUSAL_IDEMPOTENCY_KEY_INVALID);
        }

        return DB::transaction(function () use ($actor, $line, $edit, $reason, $key): PostingResult {
            $date = $this->dates->lockForProperty($line->property_id);

            if ($date === null) {
                return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $batchKey = 'edit:'.strtolower($key);
            $key = 'edit:'.$line->id;
            $existing = FolioManualBatch::query()->where('property_id', $line->property_id)->where('idempotency_key', $batchKey)->first();

            if ($existing !== null) {
                $replacement = $existing->lines()->where('property_id', $line->property_id)->where('idempotency_key', $key)->first();

                return $replacement !== null && $existing->folio_id === $line->folio_id
                    ? PostingResult::replayed(array_values($existing->lines()->where('property_id', $line->property_id)->orderBy('id')->get()->all()))
                    : PostingResult::refused(PostingResult::REFUSAL_IDEMPOTENCY_KEY_INVALID);
            }

            return $this->save($actor, $line, $edit, trim($reason), $batchKey, $date->toDateString());
        });
    }

    private function save(User $actor, FolioLine $line, EditLineData $edit, string $reason, string $batchKey, string $date): PostingResult
    {
        $folios = Folio::query()->where('property_id', $line->property_id)
            ->whereIn('id', $this->reverse->collectAffectedFolioIds($line))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $folio = $folios->get($line->folio_id);

        if ($folio === null || $folios->contains(static fn (Folio $affected): bool => $affected->status !== FolioStatus::Open)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        $liveTaxes = $this->taxes->liveTaxLines($line);
        $plan = $this->preview->plan($folio, $line, $edit, $liveTaxes);

        if ($plan['tax']->refusalReason !== null || $plan['unitAmount'] === null) {
            return PostingResult::refused($plan['tax']->refusalReason ?? PostingResult::REFUSAL_AMOUNT_INVALID);
        }

        $batch = new FolioManualBatch(['reason' => $reason, 'idempotency_key' => $batchKey]);
        $batch->property_id = $line->property_id;
        $batch->folio_id = $folio->id;
        $batch->user_id = $actor->id;
        $batch->save();

        $group = (string) Str::uuid();
        $targets = [];
        $byCode = $liveTaxes->pluck('folio_id', 'transaction_code_id');

        foreach ($plan['tax']->taxes as $tax) {
            $target = $folios->get($byCode->get($tax->transactionCodeId) ?? $folio->id);
            $targets[$tax->taxId] = $target ?? $folio;
        }

        $this->reverse->post($actor, $line, $date, postingGroup: $group);
        $replacement = ($this->post)(
            $actor, $folio, $line->transactionCode, trim($edit->description), $edit->quantity,
            $plan['unitAmount'], $plan['tax'], 'edit:'.$line->id, $date, $line->source,
            serviceDate: $line->service_date->toDateString(), taxFolios: $targets, postingGroup: $group,
            notes: $line->notes, manualBatchId: $batch->id,
        );

        $this->logEdit($actor, $folio, $line, $replacement[0], $batch, $edit);

        return PostingResult::posted($replacement);
    }

    private function logEdit(User $actor, Folio $folio, FolioLine $line, FolioLine $replacement, FolioManualBatch $batch, EditLineData $edit): void
    {
        activity()->performedOn($folio->reservation)->causedBy($actor)
            ->event('folio.line_edited')
            ->withProperties([
                'folio_id' => $folio->id,
                'folio_line_id' => $line->id,
                'new_line_id' => $replacement->id,
                'manual_batch_id' => $batch->id,
                'reason' => $batch->reason,
                'old' => ['description' => $line->description, 'unit_amount' => $line->unit_amount, 'quantity' => $line->quantity],
                'new' => ['description' => $replacement->description, 'unit_amount' => $replacement->unit_amount, 'quantity' => $edit->quantity, 'tax_ids' => $edit->taxIds],
            ])
            ->tap(static function (Activity $activity) use ($folio): void {
                $activity->property_id = $folio->property_id;
            })
            ->log('Folio line edited');

    }
}

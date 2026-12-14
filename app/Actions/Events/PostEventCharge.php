<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Actions\Folio\PostFolioCharge;
use App\Actions\Folio\PostingResult;
use App\Data\Folio\NewChargeData;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Events\EventStatus;
use App\Enums\Folio\FolioStatus;
use App\Models\Catalogues\ChargeItem;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\OpenBusinessDate;
use App\Services\Staff\StaffProperties;
use Brick\Money\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Posts one manual charge on an event folio on the property's open business date. An event has no units and no
 * routing, so the charge lands on this folio; tax uses the payer guest's nationality (a company payer has none).
 * A key that already exists on this folio returns the existing lines. Refuses a closed folio and a cancelled event.
 */
final class PostEventCharge
{
    public const string REFUSAL_EVENT_CANCELLED = 'event_cancelled';

    public function __construct(
        private OpenBusinessDate $openBusinessDate,
        private TaxCalculator $taxCalculator,
        private PostFolioCharge $postFolioCharge,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(User $actor, Event $event, Folio $folio, NewChargeData $data): PostingResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $event->property_id)) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        if (! $data->hasValidIdempotencyKey()) {
            return PostingResult::refused(PostingResult::REFUSAL_IDEMPOTENCY_KEY_INVALID);
        }

        $key = $data->idempotencyKey ?? 'manual:'.Str::uuid();

        try {
            return DB::transaction(fn (): PostingResult => $this->post($actor, $event, $folio, $data, $key));
        } catch (UniqueConstraintViolationException) {
            return $this->replayExisting($event->property_id, $folio->id, $key)
                ?? PostingResult::refused(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
        }
    }

    private function post(User $actor, Event $event, Folio $folio, NewChargeData $data, string $key): PostingResult
    {
        $propertyId = $event->property_id;
        $businessDate = $this->openBusinessDate->lockForProperty($propertyId);

        if ($businessDate === null) {
            return PostingResult::refused(PostingResult::REFUSAL_NO_BUSINESS_DATE);
        }

        $locked = Folio::query()
            ->where('property_id', $propertyId)
            ->where('event_id', $event->id)
            ->with('property.settings')
            ->lockForUpdate()
            ->find($folio->id);

        if ($locked === null) {
            return PostingResult::refused(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
        }

        $replayed = $this->replayExisting($propertyId, $locked->id, $key);

        if ($replayed !== null) {
            return $replayed;
        }

        $current = Event::query()->where('property_id', $propertyId)->with('payerGuest')->findOrFail($event->id);

        if ($current->status === EventStatus::Cancelled) {
            return PostingResult::refused(self::REFUSAL_EVENT_CANCELLED, __('A cancelled event takes no new charges.'));
        }

        if ($locked->status !== FolioStatus::Open) {
            return PostingResult::refused(PostingResult::REFUSAL_FOLIO_NOT_OPEN);
        }

        $item = $data->chargeItemId === null ? null : ChargeItem::query()
            ->where('property_id', $propertyId)
            ->where('active', true)
            ->with('transactionCode')
            ->find($data->chargeItemId);
        $code = $item?->transactionCode;

        if ($code === null || $code->kind !== TransactionKind::Charge) {
            return PostingResult::refused(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
        }

        if ($data->quantity < 1 || $data->quantity > 999) {
            return PostingResult::refused(PostingResult::REFUSAL_QUANTITY_INVALID);
        }

        if (! $data->hasValidAmount()) {
            return PostingResult::refused(PostingResult::REFUSAL_AMOUNT_INVALID);
        }

        $currency = $locked->property->settings?->currency;

        if ($currency === null) {
            return PostingResult::refused(PostingResult::REFUSAL_MISSING_PRICING_CONFIG, 'Configure the property currency before posting charges.');
        }

        $unitAmount = Money::of($data->unitAmount, $currency);
        $default = $item->default_amount === null ? null : Money::of($item->default_amount, $currency);

        if (! $item->allow_override && ($default === null || ! $unitAmount->isEqualTo($default))) {
            return PostingResult::refused(PostingResult::REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED);
        }

        $entered = $unitAmount->multipliedBy($data->quantity);
        $tax = $this->taxCalculator->calculate($locked->property, $code, $entered, (string) $data->quantity, $current->payerGuest?->nationality_code);

        if (! $tax->isCalculated()) {
            return PostingResult::refused((string) $tax->refusalReason);
        }

        if ($entered->getAmount()->isGreaterThan('9999999999.99')
            || array_any($tax->taxes, static fn ($component): bool => $component->amount->getAmount()->isGreaterThan('9999999999.99'))) {
            return PostingResult::refused(PostingResult::REFUSAL_AMOUNT_INVALID);
        }

        $lines = ($this->postFolioCharge)(
            actor: $actor,
            folio: $locked,
            code: $code,
            description: filled($data->description) ? trim((string) $data->description) : $item->name,
            quantity: $data->quantity,
            unitAmount: $unitAmount,
            tax: $tax,
            key: $key,
            postingDate: $businessDate->toDateString(),
            notes: $data->notes,
        );
        $charge = $lines[0];

        activity()->performedOn($current)->causedBy($actor)->event('folio.charge_posted')
            ->withProperties([
                'property_id' => $propertyId,
                'folio_id' => $locked->id,
                'folio_line_id' => $charge->id,
                'posting_group' => $charge->posting_group,
                'transaction_code_id' => $code->id,
                'quantity' => $data->quantity,
                'unit_amount' => $charge->unit_amount,
                'amount' => $charge->amount,
                'tax_lines' => count($lines) - 1,
                'posting_date' => $charge->posting_date->toDateString(),
            ])
            ->tap(static function (Activity $activity) use ($propertyId): void {
                $activity->property_id = $propertyId;
            })
            ->log('Charge posted to folio');

        return PostingResult::posted($lines);
    }

    private function replayExisting(int $propertyId, int $folioId, string $key): ?PostingResult
    {
        $existing = FolioLine::query()->where('property_id', $propertyId)->where('idempotency_key', $key)->first();

        if ($existing === null) {
            return null;
        }

        return $existing->folio_id === $folioId
            ? PostingResult::replayed([$existing, ...$existing->children()->orderBy('id')->get()->all()])
            : PostingResult::refused(PostingResult::REFUSAL_CHARGE_NOT_FOUND);
    }
}

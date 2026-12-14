<?php

declare(strict_types=1);

namespace App\Actions\EInvoice;

use App\Actions\Webhooks\DispatchWebhookEvent;
use App\Enums\EInvoice\EInvoiceScope;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Enums\Webhooks\WebhookEvent;
use App\Exceptions\ActionRefused;
use App\Integrations\MyInvois\MyInvoisApiException;
use App\Integrations\MyInvois\MyInvoisGatewayFactory;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a valid e-invoice inside LHDN's 72-hour window. Outside it, a credit note is the only way to adjust.
 */
final class CancelEInvoice
{
    private const int WINDOW_HOURS = 72;

    public function __construct(
        private readonly MyInvoisGatewayFactory $gateways,
        private readonly DispatchWebhookEvent $webhooks,
    ) {}

    public function __invoke(User $actor, Property $property, int $submissionId, string $reason): EInvoiceSubmission
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ActionRefused::because(__('Give a reason for the cancellation.'), 'reason_required');
        }

        [$settings, $uuid] = DB::transaction(function () use ($property, $submissionId): array {
            $settings = PropertyEInvoiceSetting::query()->where('property_id', $property->id)->lockForUpdate()->firstOrFail();
            $record = $this->find($property, $submissionId, lock: true);

            if ($record->status !== EInvoiceStatus::Valid) {
                throw ActionRefused::because(__('Only a valid e-invoice can be cancelled.'), 'not_valid');
            }
            if ($record->validated_at === null || $record->validated_at->lt(now()->subHours(self::WINDOW_HOURS))) {
                throw ActionRefused::because(__('The 72-hour cancellation window has closed. Issue a credit note instead.'), 'window_closed');
            }

            $hasLiveNote = EInvoiceSubmission::query()->where('original_submission_id', $record->id)
                ->where('scope', EInvoiceScope::CreditNote->value)
                ->whereIn('status', [EInvoiceStatus::Pending->value, EInvoiceStatus::Submitted->value, EInvoiceStatus::Valid->value])
                ->exists();
            if ($hasLiveNote) {
                throw ActionRefused::because(__('This e-invoice has a credit note LHDN has or is checking. Cancel that note first.'), 'has_live_note');
            }

            return [$settings, (string) $record->lhdn_uuid];
        });

        try {
            $this->gateways->for($settings)->cancelDocument($uuid, $reason);
        } catch (MyInvoisApiException $exception) {
            throw ActionRefused::because(
                $exception->outcomeUnknown()
                    ? __('LHDN did not confirm the cancellation. Check the status before trying again.')
                    : __('LHDN refused the cancellation. Nothing changed.'),
                $exception->outcomeUnknown() ? 'cancel_unconfirmed' : 'cancel_refused',
            );
        }

        return DB::transaction(function () use ($actor, $property, $submissionId, $reason): EInvoiceSubmission {
            $record = $this->find($property, $submissionId, lock: true);
            if ($record->status === EInvoiceStatus::Valid) {
                $record->update([
                    'status' => EInvoiceStatus::Cancelled,
                    'cancelled_at' => now(),
                    'cancelled_by' => $actor->id,
                    'cancel_reason' => $reason,
                ]);
                $this->webhooks->__invoke($property, WebhookEvent::EInvoiceCancelled, 'einvoice:'.$record->id.':cancelled', $record->refresh()->webhookData());
            }

            return $record->refresh();
        });
    }

    private function find(Property $property, int $submissionId, bool $lock): EInvoiceSubmission
    {
        $query = EInvoiceSubmission::query()->where('property_id', $property->id)->whereKey($submissionId);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }
}

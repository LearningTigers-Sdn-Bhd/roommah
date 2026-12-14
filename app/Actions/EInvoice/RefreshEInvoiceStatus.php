<?php

declare(strict_types=1);

namespace App\Actions\EInvoice;

use App\Actions\Webhooks\DispatchWebhookEvent;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Enums\Webhooks\WebhookEvent;
use App\Integrations\MyInvois\MyInvoisGatewayFactory;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use Carbon\CarbonImmutable;

/**
 * Reads LHDN's answer for a record. It never sends again: a record whose answer was lost is looked up by its
 * number first, and only marked Invalid once LHDN has had ten minutes to show it.
 */
final class RefreshEInvoiceStatus
{
    private const int NEVER_SENT_AFTER_MINUTES = 2;

    private const int LOOKUP_GIVES_UP_AFTER_MINUTES = 10;

    public function __construct(
        private readonly MyInvoisGatewayFactory $gateways,
        private readonly DispatchWebhookEvent $webhooks,
    ) {}

    public function __invoke(PropertyEInvoiceSetting $settings, EInvoiceSubmission $record): EInvoiceSubmission
    {
        return match ($record->status) {
            EInvoiceStatus::Pending => $this->checkPending($settings, $record),
            EInvoiceStatus::Submitted => $this->checkSubmitted($settings, $record),
            default => $record,
        };
    }

    private function checkPending(PropertyEInvoiceSetting $settings, EInvoiceSubmission $record): EInvoiceSubmission
    {
        if ($record->send_started_at === null) {
            if ($record->created_at->lt(now()->subMinutes(self::NEVER_SENT_AFTER_MINUTES))) {
                return $this->invalidate($record, 'never_sent');
            }

            return $record;
        }

        $sentAt = $record->send_started_at->toImmutable();
        $found = collect($this->gateways->for($settings)->searchSent($sentAt->subMinutes(2), $sentAt->addMinutes(30), $record->type->value))
            ->firstWhere('invoiceCodeNumber', $record->document_number);

        if (is_array($found) && filled($found['uuid'] ?? null)) {
            $record->update(['status' => EInvoiceStatus::Submitted, 'lhdn_uuid' => $found['uuid'], 'last_checked_at' => now()]);

            return $record->refresh();
        }

        if (now()->gte($sentAt->addMinutes(self::LOOKUP_GIVES_UP_AFTER_MINUTES))) {
            return $this->invalidate($record, 'not_found_by_lhdn');
        }

        return $record;
    }

    private function checkSubmitted(PropertyEInvoiceSetting $settings, EInvoiceSubmission $record): EInvoiceSubmission
    {
        if ($record->lhdn_uuid === null) {
            return $record;
        }

        $details = $this->gateways->for($settings)->documentDetails($record->lhdn_uuid);
        $status = (string) ($details['status'] ?? '');
        $record->update(['last_checked_at' => now()]);

        if ($status === 'Valid') {
            $record->update([
                'status' => EInvoiceStatus::Valid,
                'validated_at' => isset($details['validatedAt']) ? CarbonImmutable::parse((string) $details['validatedAt']) : now(),
                'failure_reason' => null,
            ]);
            $this->announce($record, WebhookEvent::EInvoiceValidated);

            return $record->refresh();
        }

        if ($status === 'Invalid') {
            $record->update(['status' => EInvoiceStatus::Invalid, 'failure_reason' => 'rejected', 'rejection_reasons' => $details['validationResults'] ?? $details]);
            $this->announce($record, WebhookEvent::EInvoiceRejected);

            return $record->refresh();
        }

        return $record->refresh();
    }

    private function invalidate(EInvoiceSubmission $record, string $reason): EInvoiceSubmission
    {
        $record->update(['status' => EInvoiceStatus::Invalid, 'failure_reason' => $reason, 'last_checked_at' => now()]);
        $this->announce($record, WebhookEvent::EInvoiceRejected);

        return $record->refresh();
    }

    /** One event per fact: the same status change sends once, because the subject is the record and its status. */
    private function announce(EInvoiceSubmission $record, WebhookEvent $event): void
    {
        $record->refresh();
        $this->webhooks->__invoke($record->property, $event, 'einvoice:'.$record->id.':'.$record->status->value, $record->webhookData());
    }
}

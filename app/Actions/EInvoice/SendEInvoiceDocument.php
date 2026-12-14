<?php

declare(strict_types=1);

namespace App\Actions\EInvoice;

use App\Actions\Webhooks\DispatchWebhookEvent;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Enums\Webhooks\WebhookEvent;
use App\Integrations\MyInvois\MyInvoisApiException;
use App\Integrations\MyInvois\MyInvoisGatewayFactory;
use App\Integrations\MyInvois\MyInvoisLoginFailed;
use App\Models\EInvoice\EInvoiceSubmission;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Services\EInvoice\DocumentEncoder;
use App\Services\EInvoice\DocumentSigner;
use RuntimeException;

/**
 * Sends one pending record. The claim makes a second caller send nothing. A timeout or a lost answer leaves
 * the record pending, and only the status check may move it on. Nothing here runs inside a transaction.
 */
final class SendEInvoiceDocument
{
    public function __construct(
        private readonly MyInvoisGatewayFactory $gateways,
        private readonly DocumentEncoder $encoder,
        private readonly DispatchWebhookEvent $webhooks,
        private readonly DocumentSigner $signer,
    ) {}

    public function __invoke(PropertyEInvoiceSetting $settings, EInvoiceSubmission $record): EInvoiceSubmission
    {
        $claimed = EInvoiceSubmission::query()->whereKey($record->id)
            ->where('status', EInvoiceStatus::Pending->value)->whereNull('send_started_at')
            ->update(['send_started_at' => now()]);
        if ($claimed === 0) {
            return $record->refresh();
        }

        try {
            $payload = $this->signed($settings, $record);
        } catch (RuntimeException) {
            return $this->refuse($record, 'signing_failed', [], sent: false);
        }
        // jsonb reorders keys, so the hash is taken from the exact bytes sent.
        $encoded = $this->encoder->encode($payload, $record->document_number);
        $record->update(['document_snapshot' => $payload, 'document_hash' => $encoded['documentHash']]);

        try {
            $answer = $this->gateways->for($settings)->submitDocuments([$encoded]);
        } catch (MyInvoisLoginFailed) {
            return $this->refuse($record, 'login_failed', [], sent: false);
        } catch (MyInvoisApiException $exception) {
            if ($exception->outcomeUnknown()) {
                $record->update(['failure_reason' => 'unconfirmed']);

                return $record->refresh();
            }

            return $this->refuse($record, 'refused', ['status' => $exception->statusCode], sent: true);
        } catch (RuntimeException) {
            return $this->refuse($record, 'not_sent', [], sent: false);
        }

        $accepted = $answer['acceptedDocuments'][0] ?? null;
        if (is_array($accepted) && filled($accepted['uuid'] ?? null)) {
            $record->update([
                'status' => EInvoiceStatus::Submitted,
                'lhdn_uuid' => $accepted['uuid'],
                'lhdn_submission_uid' => $answer['submissionUid'] ?? null,
                'failure_reason' => null,
                'last_checked_at' => now(),
            ]);

            return $record->refresh();
        }

        return $this->refuse($record, 'rejected', $answer['rejectedDocuments'] ?? [], sent: true);
    }

    /**
     * Version 1.1 when the property has a certificate and key, else the unsigned version 1.0.
     *
     * @return array<string, mixed>
     */
    private function signed(PropertyEInvoiceSetting $settings, EInvoiceSubmission $record): array
    {
        if (blank($settings->certificate) || blank($settings->private_key)) {
            return $record->document_snapshot;
        }

        return $this->signer->sign($record->document_snapshot, (string) $settings->certificate, (string) $settings->private_key, now());
    }

    /** @param  array<mixed>  $details */
    private function refuse(EInvoiceSubmission $record, string $reason, array $details, bool $sent): EInvoiceSubmission
    {
        $record->update([
            'status' => EInvoiceStatus::Invalid,
            'failure_reason' => $reason,
            'rejection_reasons' => $details === [] ? null : $details,
            'sent_at' => $sent ? $record->sent_at : null,
        ]);
        if ($reason === 'rejected') {
            $record->refresh();
            $this->webhooks->__invoke($record->property, WebhookEvent::EInvoiceRejected, 'einvoice:'.$record->id.':invalid', $record->webhookData());
        }

        return $record->refresh();
    }
}

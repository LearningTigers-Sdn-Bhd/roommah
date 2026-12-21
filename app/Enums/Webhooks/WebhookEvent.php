<?php

declare(strict_types=1);

namespace App\Enums\Webhooks;

/**
 * The events a property can send. Each one names a fact that already happened in Roommah.
 */
enum WebhookEvent: string
{
    case EInvoiceValidated = 'einvoice.validated';
    case EInvoiceRejected = 'einvoice.rejected';
    case EInvoiceCancelled = 'einvoice.cancelled';
    case NightAuditCompleted = 'night_audit.completed';
    /** Sent only by "Send test event". Its data is made-up sample data. */
    case Test = 'webhook.test';

    public function label(): string
    {
        return match ($this) {
            self::EInvoiceValidated => __('E-invoice accepted by LHDN'),
            self::EInvoiceRejected => __('E-invoice rejected by LHDN'),
            self::EInvoiceCancelled => __('E-invoice cancelled'),
            self::NightAuditCompleted => __('Night audit completed'),
            self::Test => __('Test event'),
        };
    }

    /**
     * Events an endpoint can pick. The test event is sent by its own button, not picked.
     *
     * @return list<self>
     */
    public static function subscribable(): array
    {
        return [self::EInvoiceValidated, self::EInvoiceRejected, self::EInvoiceCancelled, self::NightAuditCompleted];
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Enums\Payments\GatewayRefundStatus;
use App\Enums\Payments\PaymentMode;
use App\Integrations\Curlec\CurlecGateway;
use App\Integrations\Curlec\CurlecRefundRefused;
use App\Integrations\Curlec\CurlecRequestFailed;
use App\Models\Payments\GatewayRefund;
use Brick\Money\Money;

/**
 * Send a Pending refund to Curlec, once it has no Curlec ID. A refund Curlec refuses for good becomes Failed. A problem
 * worth another try keeps it Pending for `ResendWaitingOnlineRefunds`, and finance is alerted the first time. The refund
 * uses the keys of the payment's own mode, so a test payment is refunded in Curlec's test system after the site went
 * Live.
 */
final class SendOnlineRefund
{
    public function __construct(
        private CurlecGateway $gateway,
        private FailOnlineRefund $failOnlineRefund,
        private AlertOnlineRefundProblem $alert,
    ) {}

    public function __invoke(GatewayRefund $refund): void
    {
        $current = GatewayRefund::query()->with(['gatewayPayment', 'property.settings'])->findOrFail($refund->id);

        if ($current->status !== GatewayRefundStatus::Pending || $current->gateway_refund_id !== null) {
            return;
        }

        if ($current->gatewayPayment->gateway_account !== $this->gateway->account()) {
            ($this->failOnlineRefund)($current, __('The Curlec account used for this payment is not configured.'));

            return;
        }

        $currency = $current->property->settings->currency;

        try {
            $curlecRefundId = $this->gateway->refund(
                $current->gatewayPayment->mode,
                (string) $current->gatewayPayment->gateway_payment_id,
                Money::of($current->amount, $currency)->getMinorAmount()->toInt(),
                $this->receipt($current),
                $current->id,
            );
        } catch (CurlecRefundRefused $refused) {
            ($this->failOnlineRefund)($current, $refused->getMessage());

            return;
        } catch (CurlecRequestFailed $failed) {
            $isFirstProblem = $current->failure_reason === null;
            $current->forceFill(['failure_reason' => mb_substr($failed->getMessage(), 0, 255), 'updated_at' => now()])->save();

            if ($isFirstProblem) {
                ($this->alert)($current, __('A refund of :amount could not reach Curlec (:problem). It will be tried again.', [
                    'amount' => $current->amount,
                    'problem' => $failed->getMessage(),
                ]));
            }

            return;
        }

        GatewayRefund::query()
            ->whereKey($current->id)
            ->whereNull('gateway_refund_id')
            ->where('status', GatewayRefundStatus::Pending->value)
            ->update(['failure_reason' => null, 'updated_at' => now(), ...($curlecRefundId === null ? [] : ['gateway_refund_id' => $curlecRefundId])]);
    }

    /**
     * Curlec's idempotency key for this attempt. Live receipts are `refund-{id}-{attempt}`. A test refund also holds the
     * time the row was made, because every environment shares one Curlec test account and local refund IDs repeat after a
     * reset.
     */
    private function receipt(GatewayRefund $refund): string
    {
        return $refund->gatewayPayment->mode === PaymentMode::Test
            ? "refund-{$refund->id}-{$refund->created_at?->getTimestamp()}-{$refund->attempts}"
            : "refund-{$refund->id}-{$refund->attempts}";
    }
}

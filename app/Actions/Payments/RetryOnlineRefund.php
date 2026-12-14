<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Data\Payments\OnlineRefundResult;
use App\Enums\Folio\FolioStatus;
use App\Enums\Payments\GatewayRefundStatus;
use App\Jobs\Payments\SendOnlineRefundJob;
use App\Models\Folio\Folio;
use App\Models\Payments\GatewayPayment;
use App\Models\Payments\GatewayRefund;
use App\Models\Payments\GatewayRefundPart;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Payments\OnlineRefundLedger;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;

/**
 * Ask Curlec again for a Failed refund. Transitions it back to Pending with an incremented attempt count so Curlec sees
 * a fresh idempotency receipt. Refused if the refund is not Failed, any part's folio is no longer Open, or the funds
 * were already refunded another way.
 */
final class RetryOnlineRefund
{
    public function __construct(
        private OnlineRefundLedger $ledger,
        private StaffProperties $staffProperties,
    ) {}

    public function __invoke(User $actor, GatewayRefund $refund): OnlineRefundResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $refund->property_id)) {
            return OnlineRefundResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
        }

        return DB::transaction(function () use ($actor, $refund): OnlineRefundResult {
            $locked = GatewayRefund::query()
                ->where('property_id', $refund->property_id)
                ->lockForUpdate()
                ->findOrFail($refund->id);

            if (! $locked->status->canTransitionTo(GatewayRefundStatus::Pending)) {
                return OnlineRefundResult::refused(PaymentResult::REFUSAL_NOT_REFUNDABLE);
            }

            GatewayPayment::query()
                ->where('property_id', $locked->property_id)
                ->whereKey($locked->gateway_payment_id)
                ->lockForUpdate()
                ->firstOrFail();

            $parts = $locked->parts()->with('payment.folio.reservation')->orderBy('id')->get();
            $folioIds = $parts->map(static fn (GatewayRefundPart $part): int => $part->payment->folio_id)->unique()->sort()->values()->all();

            if ($folioIds !== []) {
                $folios = Folio::query()
                    ->where('property_id', $locked->property_id)
                    ->whereIn('id', $folioIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($folios->contains(static fn (Folio $folio): bool => $folio->status !== FolioStatus::Open)) {
                    return OnlineRefundResult::refused(PaymentResult::REFUSAL_FOLIO_NOT_OPEN);
                }
            }

            if (! $this->ledger->canStillRun($locked)) {
                return OnlineRefundResult::refused(PaymentResult::REFUSAL_REFUND_EXCEEDS_PAYMENT);
            }

            $locked->update([
                'status' => GatewayRefundStatus::Pending,
                'attempts' => $locked->attempts + 1,
                'gateway_refund_id' => null,
                'failure_reason' => null,
                'gateway_payload' => null,
                'requested_by' => $actor->id,
            ]);

            $first = $parts->first();

            activity()
                ->performedOn($first === null ? $locked : $first->payment->folio->reservation)
                ->causedBy($actor)
                ->event('payment.online_refund_retried')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'gateway_refund_id' => $locked->id,
                    'amount' => $locked->amount,
                    'attempts' => $locked->attempts,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Online refund retried');

            SendOnlineRefundJob::dispatch($locked->id)->afterCommit();

            return OnlineRefundResult::requested($locked);
        });
    }
}

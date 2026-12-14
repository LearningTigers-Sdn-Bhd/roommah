<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Enums\CityLedger\PaymentProofStatus;
use App\Models\CityLedger\PaymentProof;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Rejects a payment slip with a reason the company sees. Nothing is recorded in the ledger.
 */
final class RejectPaymentProof
{
    public function __invoke(User $actor, PaymentProof $proof, string $reason): bool
    {
        $trimmed = trim($reason);

        if ($trimmed === '') {
            throw new InvalidArgumentException('A rejected payment slip needs a reason.');
        }

        return DB::transaction(function () use ($actor, $proof, $trimmed): bool {
            $locked = PaymentProof::query()->where('property_id', $proof->property_id)->lockForUpdate()->findOrFail($proof->id);

            if ($locked->status !== PaymentProofStatus::Submitted) {
                return false;
            }

            $locked->forceFill([
                'status' => PaymentProofStatus::Rejected,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'reject_reason' => mb_substr($trimmed, 0, 500),
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('payment_proof.rejected')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'payment_proof_id' => $locked->id,
                    'reason' => $locked->reject_reason,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Payment proof rejected');

            return true;
        });
    }
}

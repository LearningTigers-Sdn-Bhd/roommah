<?php

declare(strict_types=1);

namespace App\Http\Requests\FrontDesk;

use App\Data\FrontDesk\GroupCheckOutCollectData;
use App\Data\FrontDesk\GroupCheckOutRow;
use App\Data\FrontDesk\OnePaymentData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates group check-out execution submissions (per-unit settlement choices and optional pooled one-payment).
 */
class CheckOutGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:200'],
            'rows.*.unit_id' => ['required', 'integer', 'min:1', 'distinct'],
            'rows.*.collect' => ['nullable', 'array'],
            'rows.*.collect.payment_method_id' => ['required_with:rows.*.collect', 'integer', 'min:1'],
            'rows.*.collect.amount' => ['required_with:rows.*.collect', 'string', 'regex:/\A\d{1,10}(\.\d{1,2})?\z/'],
            'rows.*.collect.reference' => ['nullable', 'string', 'max:120'],
            'rows.*.collect.notes' => ['nullable', 'string', 'max:500'],
            'rows.*.collect.idempotency_key' => ['required_with:rows.*.collect', 'string', 'min:8', 'max:120'],
            'rows.*.refund_amount' => ['nullable', 'string', 'regex:/\A\d{1,10}(\.\d{1,2})?\z/'],
            'rows.*.refund_key' => ['required_with:rows.*.refund_amount', 'string', 'min:8', 'max:120'],
            'rows.*.add_to_master' => ['sometimes', 'boolean'],
            'rows.*.move_refund_key' => ['nullable', 'string', 'min:8', 'max:120'],
            'one_payment' => ['nullable', 'array'],
            'one_payment.payer_unit_id' => ['required_with:one_payment', 'integer', 'min:1'],
            'one_payment.payment_method_id' => ['required_with:one_payment', 'integer', 'min:1'],
            'one_payment.amount' => ['required_with:one_payment', 'string', 'regex:/\A\d{1,10}(\.\d{1,2})?\z/'],
            'one_payment.reference' => ['nullable', 'string', 'max:120'],
            'one_payment.notes' => ['nullable', 'string', 'max:500'],
            'one_payment.idempotency_key' => ['required_with:one_payment', 'string', 'min:8', 'max:120'],
            'settle_master' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return list<int>
     */
    public function unitIds(): array
    {
        /** @var array<int, array{unit_id: int|string}> $rows */
        $rows = $this->validated('rows', []);
        $ids = array_map(static fn (array $row): int => (int) $row['unit_id'], $rows);
        $payer = $this->validated('one_payment.payer_unit_id');

        if ($payer !== null) {
            $ids[] = (int) $payer;
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<GroupCheckOutRow>
     */
    public function groupRows(): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->validated('rows', []);

        return array_map(static function (array $row): GroupCheckOutRow {
            /** @var array<string, mixed>|null $collect */
            $collect = $row['collect'] ?? null;

            return new GroupCheckOutRow(
                unitId: (int) $row['unit_id'],
                collect: $collect === null ? null : new GroupCheckOutCollectData(
                    paymentMethodId: (int) $collect['payment_method_id'],
                    amount: (string) $collect['amount'],
                    reference: isset($collect['reference']) ? (string) $collect['reference'] : null,
                    notes: isset($collect['notes']) ? (string) $collect['notes'] : null,
                    idempotencyKey: (string) $collect['idempotency_key'],
                ),
                refundAmount: isset($row['refund_amount']) ? (string) $row['refund_amount'] : null,
                refundKey: isset($row['refund_key']) ? (string) $row['refund_key'] : null,
                addToMaster: (bool) ($row['add_to_master'] ?? false),
                moveRefundKey: isset($row['move_refund_key']) ? (string) $row['move_refund_key'] : null,
            );
        }, $rows);
    }

    public function onePayment(): ?OnePaymentData
    {
        /** @var array<string, mixed>|null $one */
        $one = $this->validated('one_payment');

        if ($one === null) {
            return null;
        }

        return new OnePaymentData(
            payerUnitId: (int) $one['payer_unit_id'],
            paymentMethodId: (int) $one['payment_method_id'],
            amount: (string) $one['amount'],
            reference: isset($one['reference']) ? (string) $one['reference'] : null,
            notes: isset($one['notes']) ? (string) $one['notes'] : null,
            idempotencyKey: (string) $one['idempotency_key'],
        );
    }

    public function settleMaster(): bool
    {
        return (bool) $this->validated('settle_master', false);
    }
}

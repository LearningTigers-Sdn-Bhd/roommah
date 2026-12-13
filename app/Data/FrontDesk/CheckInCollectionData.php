<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Brick\Math\BigDecimal;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CheckInCollectionData extends Data
{
    /**
     * @param  list<array{taxId: int, name: string, amount: string, exempt: bool, waivedBy: string|null, chargedTo: string|null, payableOnMaster: bool, waivable: bool}>  $taxes
     * @param  list<array{codeId: int, name: string, count: int, perNight: bool, label: string, amount: string, isStay: bool, holdsTaxes: bool, folio: string, chargedTo: string|null, payable: bool}>  $charges
     */
    public function __construct(
        public array $taxes,
        public string $taxesTotal,
        public bool $taxesHidden,
        public ?string $deposit,
        public string $billTotal = '0.00',
        public bool $billHidden = false,
        public string $billPaid = '0.00',
        public array $charges = [],
        public string $chargesPaid = '0.00',
        public ?string $masterOwed = null,
        public string $masterPaid = '0.00',
    ) {}

    public function chargesOwed(): string
    {
        return (string) $this->unitPart(null)->plus($this->masterPart(null))->toScale(2);
    }

    /**
     * @param  list<int>  $codeIds
     */
    public function chargesFor(array $codeIds): string
    {
        return (string) $this->unitPart($codeIds)->toScale(2);
    }

    /**
     * @param  list<int>  $codeIds
     */
    public function masterChargesFor(array $codeIds): string
    {
        return (string) $this->masterPart($codeIds)->toScale(2);
    }

    /**
     * @param  list<int>  $codeIds
     */
    public function includesStay(array $codeIds): bool
    {
        return array_any(
            $this->charges,
            static fn (array $charge): bool => $charge['holdsTaxes'] && $charge['payable'] && in_array($charge['codeId'], $codeIds, true),
        );
    }

    /**
     * @param  list<int>|null  $taxIds
     */
    public function taxesFor(?array $taxIds): string
    {
        if ($this->taxesHidden) {
            return '0.00';
        }

        $total = BigDecimal::zero();

        foreach ($this->taxes as $tax) {
            if ($tax['waivedBy'] === null && ! $tax['exempt'] && ($taxIds === null || in_array($tax['taxId'], $taxIds, true))) {
                $total = $total->plus($tax['amount']);
            }
        }

        return (string) $total->toScale(2);
    }

    /**
     * @param  list<int>  $masterTaxIds
     */
    public function masterTaxesFor(array $masterTaxIds): string
    {
        $total = BigDecimal::zero();

        foreach ($this->taxes as $tax) {
            if ($tax['payableOnMaster'] && in_array($tax['taxId'], $masterTaxIds, true)) {
                $total = $total->plus($tax['amount']);
            }
        }

        return (string) $total->toScale(2);
    }

    public function isEmpty(): bool
    {
        return $this->taxes === []
            && $this->deposit === null
            && ($this->billHidden || ! BigDecimal::of($this->billTotal)->isPositive())
            && ! BigDecimal::of($this->chargesOwed())->isPositive();
    }

    /**
     * @param  list<int>|null  $codeIds
     */
    private function unitPart(?array $codeIds): BigDecimal
    {
        $all = $this->sum('unit', null);

        return BigDecimal::min($this->sum('unit', $codeIds), BigDecimal::max(BigDecimal::zero(), $all->minus($this->chargesPaid)));
    }

    /**
     * @param  list<int>|null  $codeIds
     */
    private function masterPart(?array $codeIds): BigDecimal
    {
        return $this->masterOwed === null
            ? BigDecimal::zero()
            : BigDecimal::min($this->sum('master', $codeIds), BigDecimal::of($this->masterOwed));
    }

    /**
     * @param  list<int>|null  $codeIds
     */
    private function sum(string $folio, ?array $codeIds): BigDecimal
    {
        $total = BigDecimal::zero();

        foreach ($this->charges as $charge) {
            if ($charge['payable'] && $charge['folio'] === $folio && ($codeIds === null || in_array($charge['codeId'], $codeIds, true))) {
                $total = $total->plus($charge['amount']);
            }
        }

        return $total;
    }
}

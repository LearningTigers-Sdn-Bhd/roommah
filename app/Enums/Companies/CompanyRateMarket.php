<?php

declare(strict_types=1);

namespace App\Enums\Companies;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The market a rate plan is offered to. A company with no market sees only plans open to every market.
 */
#[TypeScript]
enum CompanyRateMarket: string
{
    case All = 'all';
    case Local = 'local';
    case International = 'international';

    public function label(): string
    {
        return match ($this) {
            self::All => __('Local and international'),
            self::Local => __('Local companies only'),
            self::International => __('International companies only'),
        };
    }

    public function offersTo(?CompanyMarket $companyMarket): bool
    {
        return $this === self::All || ($companyMarket !== null && $this->value === $companyMarket->value);
    }

    /**
     * The plan market values offered to a company in the given market, for queries.
     *
     * @return list<string>
     */
    public static function valuesOfferedTo(?CompanyMarket $companyMarket): array
    {
        return $companyMarket === null ? [self::All->value] : [self::All->value, $companyMarket->value];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $market): array => ['value' => $market->value, 'label' => $market->label()],
            self::cases(),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Money\CurrencyType;
use Brick\Money\Exception\UnknownCurrencyException;
use Brick\Money\IsoCurrencyProvider;
use DateTimeZone;

final class IsoCodes
{
    /** @return list<string> */
    public static function propertyCountries(): array
    {
        $codes = [];
        foreach (DateTimeZone::listIdentifiers() as $zone) {
            $country = (new DateTimeZone($zone))->getLocation()['country_code'] ?? '';
            if (preg_match('/^[A-Z]{2}$/', $country)) {
                $codes[$country] = true;
            }
        }

        return array_keys($codes);
    }

    public static function isCountry(string $code): bool
    {
        return DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, strtoupper($code)) !== [];
    }

    /**
     * A currency in use today with at most 2 decimals, because money columns store 2.
     * Codes that start with X are metals and test codes, except the regional currencies.
     */
    public static function isCurrency(string $code): bool
    {
        $code = strtoupper($code);

        if (preg_match('/^X(?!AF|CD|CG|OF|PF)/', $code) === 1) {
            return false;
        }

        try {
            $currency = IsoCurrencyProvider::getInstance()->getCurrency($code);
        } catch (UnknownCurrencyException) {
            return false;
        }

        return $currency->getCurrencyType() === CurrencyType::IsoCurrent
            && $currency->getDefaultFractionDigits() <= 2;
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeZone;
use NumberFormatter;
use ResourceBundle;

final class IsoCodes
{
    public static function isCountry(string $code): bool
    {
        return DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, strtoupper($code)) !== [];
    }

    /**
     * A currency with at most 2 decimals, because money columns store 2.
     * Codes that start with X are metals and test codes, except the regional currencies.
     *
     * shortcut: the PHP intl list includes retired currencies, use brick/money's list once phase 04 installs it.
     */
    public static function isCurrency(string $code): bool
    {
        $code = strtoupper($code);

        if (preg_match('/^X(?!AF|CD|CG|OF|PF)/', $code) === 1) {
            return false;
        }

        $currencies = ResourceBundle::create('en', 'ICUDATA-curr')?->get('Currencies');

        if (! $currencies instanceof ResourceBundle || $currencies->get($code) === null) {
            return false;
        }

        $decimals = (new NumberFormatter("en@currency={$code}", NumberFormatter::CURRENCY))
            ->getAttribute(NumberFormatter::FRACTION_DIGITS);

        return $decimals <= 2;
    }
}

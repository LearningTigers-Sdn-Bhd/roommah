<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use Brick\Money\Exception\UnknownCurrencyException;
use Brick\Money\IsoCurrencyProvider;
use Closure;
use Illuminate\Support\Str;

final class CatalogueRules
{
    /**
     * Typed text, trimmed. Anything that is not text becomes empty, so `required` answers instead of an error page.
     */
    public static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    public static function normalizeCode(mixed $code): string
    {
        return Str::of(self::text($code))->upper()->replaceMatches('/[^A-Z0-9]+/', '_')->trim('_')->toString();
    }

    /**
     * @return list<mixed>
     */
    public static function code(Property $property, ?int $ownTransactionCodeId = null): array
    {
        return [
            'required', 'string', 'max:20', 'regex:/^[A-Z0-9]+(?:_[A-Z0-9]+)*$/',
            function (string $attribute, mixed $value, Closure $fail) use ($property, $ownTransactionCodeId): void {
                $taken = TransactionCode::query()
                    ->where('property_id', $property->id)
                    ->whereRaw('lower(code) = ?', [mb_strtolower((string) $value)])
                    ->when($ownTransactionCodeId !== null, fn ($query) => $query->whereKeyNot($ownTransactionCodeId))
                    ->exists();

                if ($taken) {
                    $fail(__('The code :code is already in use.', ['code' => $value]));
                }
            },
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function name(Property $property, ?int $ownChargeItemId = null): array
    {
        return [
            'required', 'string', 'max:100',
            function (string $attribute, mixed $value, Closure $fail) use ($property, $ownChargeItemId): void {
                $taken = ChargeItem::query()
                    ->where('property_id', $property->id)
                    ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                    ->when($ownChargeItemId !== null, fn ($query) => $query->whereKeyNot($ownChargeItemId))
                    ->exists();

                if ($taken) {
                    $fail(__('Another charge item already uses this name.'));
                }
            },
        ];
    }

    /**
     * The currency of a property has at most two decimals here, but a currency may have zero.
     *
     * @return list<mixed>
     */
    public static function money(Property $property): array
    {
        return ['bail', 'numeric', self::atMostDecimals(self::currencyDecimals($property))];
    }

    /**
     * @return list<mixed>
     */
    public static function percent(): array
    {
        return ['bail', 'numeric', self::atMostDecimals(2)];
    }

    public static function hasAtMostDecimals(mixed $value, int $decimals): bool
    {
        $pattern = $decimals === 0 ? '/^\d+$/' : '/^\d+(?:\.\d{1,'.$decimals.'})?$/';

        return is_scalar($value) && preg_match($pattern, (string) $value) === 1;
    }

    public static function decimalsMessage(int $decimals): string
    {
        return $decimals === 0
            ? __('Use a whole amount. This property currency has no decimals.')
            : __('Use at most :count decimals.', ['count' => $decimals]);
    }

    private static function atMostDecimals(int $decimals): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($decimals): void {
            if (! self::hasAtMostDecimals($value, $decimals)) {
                $fail(self::decimalsMessage($decimals));
            }
        };
    }

    public static function currencyDecimals(Property $property): int
    {
        $currency = strtoupper((string) $property->settings?->currency);

        try {
            return IsoCurrencyProvider::getInstance()->getCurrency($currency)->getDefaultFractionDigits();
        } catch (UnknownCurrencyException) {
            return 2;
        }
    }
}

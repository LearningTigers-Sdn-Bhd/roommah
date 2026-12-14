<?php

declare(strict_types=1);

namespace App\Http\Requests\CityLedger;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Optional `from`, `to` and `as_at` dates. A missing or malformed date falls back to the business date,
 * so a bad link never shows an error page.
 */
final class StatementRangeRequest extends FormRequest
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
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'as_at' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function fromDate(CarbonImmutable $businessDate): CarbonImmutable
    {
        return $this->queryDate('from') ?? $businessDate->startOfMonth();
    }

    public function toDate(CarbonImmutable $businessDate): CarbonImmutable
    {
        return $this->queryDate('to') ?? $businessDate;
    }

    public function asAtDate(CarbonImmutable $businessDate): CarbonImmutable
    {
        return $this->queryDate('as_at') ?? $businessDate;
    }

    private function queryDate(string $key): ?CarbonImmutable
    {
        $value = $this->query($key);

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            ? CarbonImmutable::parse($value)->startOfDay()
            : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class OwnerBookingsRequest extends FormRequest
{
    public const int MAX_DAYS = 366;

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
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'room' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /**
     * A range longer than a year is refused with 422.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->filled(['from', 'to'])) {
                return;
            }

            if (CarbonImmutable::parse((string) $this->query('from'))->diffInDays(CarbonImmutable::parse((string) $this->query('to'))) > self::MAX_DAYS) {
                $validator->errors()->add('to', __('Choose a range of at most a year.'));
            }
        }];
    }

    public function from(CarbonImmutable $today): CarbonImmutable
    {
        $from = $this->validated('from');

        return is_string($from) ? CarbonImmutable::createFromFormat('!Y-m-d', $from) : $today->subDays(30);
    }

    public function to(CarbonImmutable $today): CarbonImmutable
    {
        $to = $this->validated('to');

        return is_string($to) ? CarbonImmutable::createFromFormat('!Y-m-d', $to) : $today->addDays(90);
    }

    public function room(): ?int
    {
        $room = $this->validated('room');

        return $room === null ? null : (int) $room;
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }
}

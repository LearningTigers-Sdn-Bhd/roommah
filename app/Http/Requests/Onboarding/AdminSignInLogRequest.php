<?php

declare(strict_types=1);

namespace App\Http\Requests\Onboarding;

use App\Enums\Accounts\SignInResult;
use App\Support\PageSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AdminSignInLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPlatformAdmin() === true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'result' => ['nullable', 'string', Rule::enum(SignInResult::class)],
            'from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'property' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', Rule::in(['occurred_at', '-occurred_at'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer'],
        ];
    }

    public function perPage(): int
    {
        return PageSize::from($this->integer('per_page'));
    }

    public function search(): ?string
    {
        return $this->text('search');
    }

    public function result(): ?SignInResult
    {
        $value = $this->text('result');

        return $value === null ? null : SignInResult::from($value);
    }

    public function propertyId(): ?int
    {
        $value = $this->validated()['property'] ?? null;

        return $value === null ? null : (int) $value;
    }

    public function oldestFirst(): bool
    {
        return $this->text('sort') === 'occurred_at';
    }

    public function sort(): string
    {
        return $this->oldestFirst() ? 'occurred_at' : '-occurred_at';
    }

    public function fromDate(): ?string
    {
        return $this->text('from');
    }

    public function toDate(): ?string
    {
        return $this->text('to');
    }

    private function text(string $key): ?string
    {
        $value = $this->validated()[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use App\Enums\Notifications\MailStatus;
use App\Support\PageSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AdminMailLogIndexRequest extends FormRequest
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
            'status' => ['nullable', 'string', Rule::enum(MailStatus::class)],
            'type' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z_][A-Za-z0-9_]*$/D'],
            'property' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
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
        $value = $this->validated()['search'] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function status(): ?MailStatus
    {
        $value = $this->validated()['status'] ?? null;

        return is_string($value) && $value !== '' ? MailStatus::from($value) : null;
    }

    public function notificationType(): ?string
    {
        $value = $this->validated()['type'] ?? null;

        return is_string($value) ? $value : null;
    }

    public function propertyId(): ?int
    {
        $value = $this->validated()['property'] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    public function fromDate(): ?string
    {
        $value = $this->validated()['from'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function toDate(): ?string
    {
        $value = $this->validated()['to'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}

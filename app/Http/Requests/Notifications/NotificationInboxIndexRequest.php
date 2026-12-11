<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use App\Enums\Notifications\NotificationInboxTab;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class NotificationInboxIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'tab' => ['nullable', 'string', Rule::enum(NotificationInboxTab::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function tab(): NotificationInboxTab
    {
        $validated = $this->validated();

        return isset($validated['tab']) && is_string($validated['tab'])
            ? NotificationInboxTab::from($validated['tab'])
            : NotificationInboxTab::All;
    }
}

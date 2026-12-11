<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateNotificationPreferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Include route parameters in validation so unknown types and channels
     * are refused with a 422 validation error.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return [
            ...$this->all(),
            'type' => $this->route('type'),
            'channel' => $this->route('channel'),
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::enum(NotificationType::class)],
            'channel' => ['required', 'string', Rule::enum(NotificationChannel::class)],
            'enabled' => ['required', 'boolean'],
        ];
    }

    public function notificationType(): NotificationType
    {
        /** @var string $value */
        $value = $this->validated()['type'];

        return NotificationType::from($value);
    }

    public function notificationChannel(): NotificationChannel
    {
        /** @var string $value */
        $value = $this->validated()['channel'];

        return NotificationChannel::from($value);
    }

    public function enabled(): bool
    {
        return (bool) $this->validated()['enabled'];
    }
}

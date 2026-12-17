<?php

declare(strict_types=1);

namespace App\Notifications\Onboarding;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Notifications\Notifications\PropertyNotification;
use App\Support\SupportViewer;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

final class SupportMoneyCorrected extends PropertyNotification
{
    private readonly string $path;

    private readonly string $action;

    public function __construct(Property $property, string $route)
    {
        parent::__construct(NotificationType::SupportMoneyCorrection, $property->id);
        $this->path = route('property.dashboard', $property, absolute: false);
        $this->action = Str::of($route)->replace(['.store', '.', '-'], ['', ' ', ' '])->toString();
    }

    /** @return array{title: string, body: string, url: string} */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __('Money correction by support'),
            'body' => __(':name made a money correction at your property (:action).', ['name' => SupportViewer::HOTEL_NAME, 'action' => $this->action]),
            'url' => $this->path,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toDatabase($notifiable);

        return (new MailMessage)->subject($data['title'])->line($data['body'])->action(__('Open property'), url($data['url']));
    }
}

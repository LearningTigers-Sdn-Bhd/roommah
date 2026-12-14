<?php

declare(strict_types=1);

namespace App\Notifications\Onboarding;

use App\Models\Property\Property;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class GoLiveReviewNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    private readonly string $name;

    private readonly string $path;

    public function __construct(Property $property)
    {
        $this->name = $property->name;
        $this->path = route('admin.properties.go-live.review', $property, absolute: false);
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject(__('Go-live review requested'))
            ->line(__('Review setup for :name.', ['name' => $this->name]))
            ->action(__('Open review'), url($this->path));
    }
}

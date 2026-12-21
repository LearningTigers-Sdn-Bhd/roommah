<?php

declare(strict_types=1);

namespace App\Notifications\NightAudit;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Notifications\Notifications\PropertyNotification;
use Illuminate\Notifications\Messages\MailMessage;

final class NightAuditResultNotification extends PropertyNotification
{
    public readonly string $path;

    public readonly string $title;

    /** @param list<string> $lines */
    public function __construct(NotificationType $type, Property $property, string $date, int $attempt, public readonly int $exceptionCount, public readonly array $lines)
    {
        parent::__construct($type, $property->id);
        $this->path = route('property.dashboard', ['property' => $property->code, 'night-audit' => 1], absolute: false);
        $this->title = __(':property — :result for :date (attempt :attempt)', ['property' => $property->name, 'result' => $type->label(), 'date' => $date, 'attempt' => $attempt]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->title);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action(__('Review night audit'), url($this->path));
    }

    /** @return array<string,string> */
    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->type === NotificationType::NightAuditFailed ? $this->lines[0] : __('Open exceptions at close — :count', ['count' => $this->exceptionCount]), 'url' => $this->path];
    }
}

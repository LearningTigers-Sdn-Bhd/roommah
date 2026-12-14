<?php

declare(strict_types=1);

namespace App\Enums\AiAssistant;

enum AiOutcome: string
{
    case Answered = 'answered';
    case Escalated = 'escalated';
    case Failed = 'failed';
    case CapReached = 'cap_reached';
}

<?php

declare(strict_types=1);

namespace App\Enums\AiAssistant;

enum AiScope: string
{
    case Concierge = 'concierge';
    case StayDetails = 'stay_details';
    case RoomQuotes = 'room_quotes';
    case Api = 'api';
}

<?php

declare(strict_types=1);

namespace App\Enums\AiAssistant;

enum AiPlace: string
{
    case Lobby = 'lobby';
    case Stay = 'stay';
    case Api = 'api';
}

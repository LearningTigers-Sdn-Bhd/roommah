<?php

declare(strict_types=1);

namespace App\Services\AiAssistant;

final class ChatText
{
    public static function redact(string $text): string
    {
        // Chat is not an identity or payment channel; remove common contact and credential formats before storing or prompting.
        return preg_replace('/\b\d{4}-\d{2}-\d{2}\b(*SKIP)(*F)|https?:\/\/[^\s<>]+|[\pL\pN._%+\-]+@[\pL\pN.\-]+\.[\pL]{2,}|(?<!\w)\+?\d(?:[ .()-]*\d){5,}(?!\w)/iu', '[redacted]', $text) ?? '';
    }
}

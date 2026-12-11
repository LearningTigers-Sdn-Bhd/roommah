<?php

declare(strict_types=1);

namespace App\Support;

use Inertia\Inertia;

final class Toast
{
    public static function success(string $message): void
    {
        self::flash('success', $message);
    }

    public static function error(string $message): void
    {
        self::flash('error', $message);
    }

    public static function info(string $message): void
    {
        self::flash('info', $message);
    }

    public static function warning(string $message): void
    {
        self::flash('warning', $message);
    }

    /**
     * @return array{type: string, message: string}
     */
    public static function payload(string $type, string $message): array
    {
        return [
            'type' => $type,
            'message' => $message,
        ];
    }

    private static function flash(string $type, string $message): void
    {
        Inertia::flash('toast', self::payload($type, $message));
    }
}

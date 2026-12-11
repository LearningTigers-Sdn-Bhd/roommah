<?php

declare(strict_types=1);

namespace App\Services\Accounts;

final class DeviceDescriber
{
    /**
     * @var array<string, string>
     */
    private const array OPERATING_SYSTEMS = [
        '/iPhone|iPod/' => 'iOS',
        '/iPad/' => 'iPadOS',
        '/Android/' => 'Android',
        '/CrOS/' => 'ChromeOS',
        '/Windows/' => 'Windows',
        '/Macintosh|Mac OS X/' => 'macOS',
        '/Linux/' => 'Linux',
    ];

    /**
     * @var array<string, string>
     */
    private const array BROWSERS = [
        '/Edg(e|A|iOS)?\//' => 'Edge',
        '/OPR\/|Opera/' => 'Opera',
        '/SamsungBrowser\//' => 'Samsung Internet',
        '/Firefox\/|FxiOS\//' => 'Firefox',
        '/Chrome\/|CriOS\//' => 'Chrome',
        '/Safari\//' => 'Safari',
    ];

    /**
     * @return array{os: string|null, browser: string|null}
     */
    public function describe(?string $userAgent): array
    {
        return [
            'os' => $this->firstMatch(self::OPERATING_SYSTEMS, (string) $userAgent),
            'browser' => $this->firstMatch(self::BROWSERS, (string) $userAgent),
        ];
    }

    public function label(?string $userAgent): ?string
    {
        $device = $this->describe($userAgent);

        return collect([$device['browser'], $device['os']])->filter()->implode(' on ') ?: null;
    }

    /**
     * @param  array<string, string>  $patterns
     */
    private function firstMatch(array $patterns, string $userAgent): ?string
    {
        foreach ($patterns as $pattern => $name) {
            if (preg_match($pattern, $userAgent) === 1) {
                return $name;
            }
        }

        return null;
    }
}

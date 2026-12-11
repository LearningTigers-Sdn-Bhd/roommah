<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use Illuminate\Http\Request;

final class VisitorLocation
{
    public function countryCode(Request $request): ?string
    {
        $code = strtoupper((string) $request->header('CF-IPCountry'));

        return preg_match('/^[A-Z]{2}$/', $code) === 1 && $code !== 'XX' ? $code : null;
    }

    public function place(Request $request, string $header): ?string
    {
        $value = trim((string) $request->header($header));

        return $value === '' ? null : mb_substr($value, 0, 80);
    }

    public function label(Request $request): ?string
    {
        return collect([$this->place($request, 'cf-ipcity'), $this->countryCode($request)])->filter()->implode(', ') ?: null;
    }
}

<?php

declare(strict_types=1);

use App\Integrations\Webhooks\WebhookTransport;

test('the curl pin wraps an IPv6 address in brackets and leaves IPv4 as is', function (): void {
    expect(WebhookTransport::resolveEntry('hooks.example.com', 443, '2606:4700::1111'))->toBe('hooks.example.com:443:[2606:4700::1111]')
        ->and(WebhookTransport::resolveEntry('hooks.example.com', 443, '203.0.113.7'))->toBe('hooks.example.com:443:203.0.113.7');
});

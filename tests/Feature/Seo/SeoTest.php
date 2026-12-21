<?php

declare(strict_types=1);

it('serves a sitemap with only the landing page', function (): void {
    $this->get('/sitemap.xml')->assertOk()->assertSee(url('/'), false)->assertHeaderMissing('X-Robots-Tag');
});

it('points robots.txt at the sitemap', function (): void {
    $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.url('/sitemap.xml'), false);
});

it('indexes the landing page with a canonical link', function (): void {
    $this->get('/')->assertOk()
        ->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('<link rel="canonical" href="'.url('/').'">', false)
        ->assertSee('application/ld+json', false);
});

it('keeps every other page out of search results', function (): void {
    $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get('/dashboard')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

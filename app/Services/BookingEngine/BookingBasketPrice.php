<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use Brick\Money\Money;

/**
 * What `BookingBasket` works out: one offer for each line and the totals, or a stable refusal code with a message that is
 * safe to show.
 */
final readonly class BookingBasketPrice
{
    /**
     * @param  list<BookingOffer>|null  $offers  In line order.
     */
    private function __construct(
        public ?array $offers,
        public ?Money $onlineTotal,
        public ?Money $deskTotal,
        public ?string $refusal,
        public ?string $message,
    ) {}

    /**
     * @param  list<BookingOffer>  $offers
     */
    public static function priced(array $offers, Money $onlineTotal, Money $deskTotal): self
    {
        return new self($offers, $onlineTotal, $deskTotal, null, null);
    }

    public static function refused(string $refusal, string $message): self
    {
        return new self(null, null, null, $refusal, $message);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}

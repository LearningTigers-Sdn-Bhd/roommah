<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Enums\Companies\CompanyStatus;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Services\Reservations\BookingQuote;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Prices a company's lines and checks availability. The quote endpoint and the booking both use it, so the total
 * the company confirms is the total that is checked.
 */
final class PortalQuote
{
    public const string REFUSAL_COMPANY_SUSPENDED = 'company_suspended';

    public const string REFUSAL_PLAN_NOT_VISIBLE = 'plan_not_visible';

    public const string REFUSAL_NOT_AVAILABLE = 'not_available';

    public function __construct(
        private BookingQuote $bookingQuote,
        private PortalRatePlans $ratePlans,
    ) {}

    /**
     * @param  list<array{room_type_id: int, rate_plan_id: int, adults: int, child_ages: list<int>, beds: int}>  $lines
     * @return array{total: string, lines: list<array{line_total: string, available: int}>}|string A refusal code.
     */
    public function price(Property $property, Company $company, CarbonImmutable $arrival, CarbonImmutable $departure, array $lines): array|string
    {
        if ($company->status !== CompanyStatus::Active) {
            return self::REFUSAL_COMPANY_SUSPENDED;
        }

        $total = BigDecimal::zero();
        $priced = [];

        foreach ($lines as $line) {
            if (! $this->ratePlans->isVisible($company, $line['rate_plan_id'])) {
                return self::REFUSAL_PLAN_NOT_VISIBLE;
            }

            $quote = $this->bookingQuote->line($property, $line['room_type_id'], $line['rate_plan_id'], $arrival, $departure, $line['adults'], $line['child_ages'], $line['beds']);

            if ($quote->errors !== [] || $quote->available < $line['beds']) {
                return self::REFUSAL_NOT_AVAILABLE;
            }

            $total = $total->plus($quote->lineTotal);
            $priced[] = ['line_total' => (string) $quote->lineTotal, 'available' => (int) $quote->available];
        }

        return ['total' => (string) $total->toScale(2), 'lines' => $priced];
    }
}

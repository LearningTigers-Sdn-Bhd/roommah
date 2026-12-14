<?php

declare(strict_types=1);

namespace App\Actions\AiAssistant;

use App\Ai\AssistantContext;
use App\Data\BookingEngine\NewBookingHoldLineData;
use App\Enums\AiAssistant\AiScope;
use App\Models\AiAssistant\ConciergeQuote;
use App\Services\AiAssistant\AssistantAccess;
use App\Services\AiAssistant\ConciergeQuotes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateConciergeQuote
{
    public function __construct(private readonly AssistantAccess $access, private readonly ConciergeQuotes $quotes) {}

    /** @return array{url: string, expires_at: string} */
    public function __invoke(AssistantContext $context, CarbonImmutable $arrival, CarbonImmutable $departure, NewBookingHoldLineData $line): array
    {
        $property = $this->access->check($context, AiScope::RoomQuotes)['property'] ?? null;
        abort_if($property === null, 404);
        $slug = $this->quotes->requireMicrosite($property);
        $this->quotes->price($property, $arrival, $departure, $line);
        $token = Str::random(64);
        $expiresAt = now()->addMinutes(30);

        DB::transaction(static function () use ($property, $line, $arrival, $departure, $token, $expiresAt): void {
            $quote = ConciergeQuote::query()->create([
                'property_id' => $property->id, 'room_type_id' => $line->roomTypeId, 'rate_plan_id' => $line->ratePlanId,
                'arrival_date' => $arrival, 'departure_date' => $departure, 'adults' => $line->adults,
                'token_hash' => hash('sha256', $token), 'expires_at' => $expiresAt,
            ]);
            $quote->children()->createMany(array_map(static fn (int $age): array => ['age' => $age], $line->childAges));
        });

        $base = rtrim((string) config('booking.site_url'), '/');

        return ['url' => $base.'/'.rawurlencode($slug).'/book?quote='.$token, 'expires_at' => $expiresAt->toIso8601String()];
    }
}

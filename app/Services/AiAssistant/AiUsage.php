<?php

declare(strict_types=1);

namespace App\Services\AiAssistant;

use App\Models\AiAssistant\AiTurn;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyToday;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\Paginator;
use Laravel\Ai\Responses\Data\TextUsage;

final class AiUsage
{
    public function __construct(private readonly PropertyToday $today) {}

    public function spent(Property $property): int
    {
        $start = $this->today->now($property)->startOfMonth();

        return (int) AiTurn::query()->where('property_id', $property->id)
            ->where('created_at', '>=', $start->utc())->where('created_at', '<', $start->addMonth()->utc())->sum('cost_micros');
    }

    /** @return Paginator<int, AiTurn> */
    public function log(Property $property): Paginator
    {
        return AiTurn::query()->where('property_id', $property->id)->latest('id')->simplePaginate(50,
            ['id', 'outcome', 'model', 'input_tokens', 'cached_input_tokens', 'output_tokens', 'cost_micros', 'created_at']);
    }

    /** @return array{model: string, input_tokens: int, cached_input_tokens: int, output_tokens: int, cost_micros: int} */
    public function measure(TextUsage $usage): array
    {
        $input = max(0, $usage->inputTokens);
        $cached = max(0, min($input, $usage->cacheReadInputTokens ?? 0));
        $output = max(0, $usage->outputTokens);
        $cost = BigDecimal::of((string) config('ai-assistant.input'))->multipliedBy($input - $cached)
            ->plus(BigDecimal::of((string) config('ai-assistant.cached_input'))->multipliedBy($cached))
            ->plus(BigDecimal::of((string) config('ai-assistant.output'))->multipliedBy($output));

        return ['model' => (string) config('ai-assistant.model'), 'input_tokens' => $input, 'cached_input_tokens' => $cached,
            'output_tokens' => $output, 'cost_micros' => $cost->toScale(0, RoundingMode::Ceiling)->toInt()];
    }

    public static function retentionCutoff(): CarbonImmutable
    {
        return now()->toImmutable()->subDays(90);
    }
}

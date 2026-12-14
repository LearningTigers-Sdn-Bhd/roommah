<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\AssistantContext;
use App\Enums\AiAssistant\AiScope;
use App\Models\Rooms\RoomType;
use App\Services\AiAssistant\AssistantAccess;
use App\Services\SelfCheckIn\GuestStayBill;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

final class ReadMyStay implements Tool
{
    public function __construct(
        private readonly AssistantContext $context,
        private readonly AssistantAccess $access,
        private readonly GuestStayBill $bill,
    ) {}

    public function description(): string
    {
        return 'Read dates, status, room type and balance for the guest’s own stay. This tool accepts no arguments.';
    }

    public function handle(Request $request): string
    {
        $stay = $this->access->check($this->context, AiScope::StayDetails)['stay'] ?? null;
        if ($stay === null || $request->all() !== []) {
            return AssistantAccess::UNAVAILABLE;
        }

        $roomType = RoomType::query()->where('property_id', $stay->property_id)->whereKey($stay->room_type_id)->value('name');
        $bill = $this->bill->for($stay);

        return json_encode([
            'status' => $stay->status->value,
            'arrival_date' => $stay->arrival_date->toDateString(),
            'departure_date' => $stay->departure_date->toDateString(),
            'room_type' => $roomType,
            'balance_due' => $bill['balance'],
            'currency' => $bill['currency'],
            'note' => $bill['assistanceRequired'] ? 'Ask the front desk about this balance.' : 'Use the stay page for payment.',
        ], JSON_THROW_ON_ERROR);
    }

    /** @return array{} */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}

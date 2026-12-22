<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Actions\GuestRequests\OpenGuestRequest;
use App\Enums\GuestRequests\GuestRequestSource;
use App\Enums\GuestRequests\GuestRequestStatus;
use App\Enums\GuestRequests\GuestRequestType;
use App\Enums\Reservations\UnitStatus;
use App\Events\GuestRequests\GuestRequestReceived;
use App\Exceptions\ActionRefused;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Property\Property;
use App\Services\SelfCheckIn\StayAccess;
use Illuminate\Support\Facades\DB;

final class SubmitGuestStayRequest
{
    public function __construct(private StayAccess $access, private OpenGuestRequest $open) {}

    public function __invoke(Property $property, int $grantId, GuestRequestType $type, string $details, bool $refund = false): void
    {
        DB::transaction(function () use ($property, $grantId, $type, $details, $refund): void {
            $stay = $this->access->resolve($property, $grantId, forUpdate: true);
            if ($stay === null || $stay->status !== UnitStatus::CheckedIn) {
                throw ActionRefused::because(__('Stay access unavailable.'), 'stay_access_unavailable', 404);
            }
            $pending = GuestRequest::query()->where('property_id', $property->id)->where('reservation_unit_id', $stay->id)
                ->whereIn('status', [GuestRequestStatus::Open, GuestRequestStatus::InProgress]);
            if ($pending->count() >= 5 || ($refund && $pending->where('source', GuestRequestSource::Concierge)->where('details', 'like', 'Refund request:%')->exists())) {
                throw ActionRefused::because(__('A request is already awaiting staff. Ask the front desk if you need further help.'), 'request_limit', 409);
            }
            $result = ($this->open)(null, $property, $type, GuestRequestSource::Concierge, $refund ? 'Refund request: '.$details : $details, $stay, null);
            if ($result->request === null) {
                throw ActionRefused::because(__('Ask the front desk for help with this request.'), 'assistance_required', 409);
            }
            event(new GuestRequestReceived($property->id, $result->request->room?->number));
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guests;

use App\Data\Guests\GuestMatchData;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\GuestMatchRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Guests\GuestMatcher;
use Illuminate\Http\JsonResponse;

final class GuestMatchController extends Controller
{
    public function __invoke(GuestMatchRequest $request, Property $property, GuestMatcher $guestMatcher): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<int|string, string> $rawIdNumbers */
        $rawIdNumbers = $request->validated('id_numbers') ?? [];
        $excludeId = $request->validated('exclude_guest_id');

        $matches = $guestMatcher->find(
            property: $property,
            name: is_string($request->validated('name')) ? $request->validated('name') : null,
            email: is_string($request->validated('email')) ? $request->validated('email') : null,
            phone: is_string($request->validated('phone')) ? $request->validated('phone') : null,
            dateOfBirth: is_string($request->validated('date_of_birth')) ? $request->validated('date_of_birth') : null,
            idNumbers: array_values($rawIdNumbers),
            includeIdNumbers: $user->can(PermissionEnum::GuestsViewDocuments->value),
            excludeGuestId: is_numeric($excludeId) ? (int) $excludeId : null,
        );

        return response()->json([
            'matches' => array_map(
                static fn (array $match): GuestMatchData => GuestMatchData::fromMatch($match),
                $matches,
            ),
        ]);
    }
}

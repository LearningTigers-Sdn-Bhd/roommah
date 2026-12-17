<?php

declare(strict_types=1);

namespace App\Http\Controllers\Channels;

use App\Actions\Channels\ManageOtaAccount;
use App\Http\Requests\Channels\OtaAccountRequest;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\JsonResponse;

final class OtaAccountController
{
    public function __construct(private readonly ManageOtaAccount $manage) {}

    public function store(OtaAccountRequest $request, Property $property): JsonResponse
    {
        return $this->run($request, $property, __FUNCTION__, null);
    }

    public function update(OtaAccountRequest $request, Property $property, int $account): JsonResponse
    {
        return $this->run($request, $property, __FUNCTION__, $account);
    }

    public function destroy(OtaAccountRequest $request, Property $property, int $account): JsonResponse
    {
        return $this->run($request, $property, __FUNCTION__, $account);
    }

    public function process(OtaAccountRequest $request, Property $property, int $account): JsonResponse
    {
        return $this->run($request, $property, __FUNCTION__, $account);
    }

    public function reveal(OtaAccountRequest $request, Property $property, int $account): JsonResponse
    {
        return $this->run($request, $property, __FUNCTION__, $account);
    }

    private function run(OtaAccountRequest $request, Property $property, string $operation, ?int $account): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = ($this->manage)($property, $actor, $request->routeIs('admin.*'), $operation, $account, $request->validated());

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}

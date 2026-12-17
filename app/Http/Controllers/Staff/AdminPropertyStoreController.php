<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Actions\Staff\CreatePropertyWithOwner;
use App\Enums\Property\PropertyType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreAdminPropertyWithOwnerRequest;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class AdminPropertyStoreController extends Controller
{
    public function __invoke(
        StoreAdminPropertyWithOwnerRequest $request,
        CreatePropertyWithOwner $createPropertyWithOwner,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $property = $createPropertyWithOwner(
            admin: $actor,
            name: (string) $validated['name'],
            type: PropertyType::from((string) $validated['type']),
            unitOwners: $request->boolean('unit_owners'),
            initialPassword: $validated['password'] ?? null,
            ownerName: $validated['owner_name'] ?? null,
            ownerEmail: (string) $validated['owner_email'],
            countryCode: isset($validated['country_code']) ? (string) $validated['country_code'] : 'MY',
        );

        Toast::success(__(isset($validated['password']) ? 'Property :code and owner account created.' : 'Property :code created and owner invited.', ['code' => $property->code]));

        return to_route('admin.properties.show', ['property' => $property->code]);
    }
}

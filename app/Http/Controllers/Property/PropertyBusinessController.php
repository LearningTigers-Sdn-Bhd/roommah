<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Actions\Property\SavePropertyBusiness;
use App\Data\Property\PropertyLicenceData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\UpdatePropertyBusinessRequest;
use App\Models\Property\Property;
use App\Models\Property\PropertyLicence;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PropertyBusinessController extends Controller
{
    public function edit(Property $property): Response
    {
        $licences = $property->licences()
            ->get()
            ->map(static fn (PropertyLicence $licence): PropertyLicenceData => PropertyLicenceData::fromLicence($licence))
            ->values()
            ->all();

        return Inertia::render('property/settings/business', [
            'legal_name' => $property->legal_name,
            'registration_number' => $property->registration_number,
            'tin' => $property->tin,
            'licences' => $licences,
        ]);
    }

    public function update(
        UpdatePropertyBusinessRequest $request,
        Property $property,
        SavePropertyBusiness $saveBusiness,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{legal_name?: string|null, registration_number?: string|null, tin?: string|null, licences: list<array{id?: int|null, issuer: string, number: string, expires_on?: string|null, show_on_documents: bool}>} $validated */
        $validated = $request->validated();

        $licences = array_map(static fn (array $row): array => [
            'id' => isset($row['id']) ? (int) $row['id'] : null,
            'issuer' => $row['issuer'],
            'number' => $row['number'],
            'expires_on' => $row['expires_on'] ?? null,
            'show_on_documents' => (bool) $row['show_on_documents'],
        ], $validated['licences']);

        $saveBusiness($actor, $property, [
            'legal_name' => $validated['legal_name'] ?? null,
            'registration_number' => $validated['registration_number'] ?? null,
            'tin' => $validated['tin'] ?? null,
        ], $licences);

        Toast::success(__('Business details saved.'));

        return to_route('property.settings.business', ['property' => $property->code]);
    }
}

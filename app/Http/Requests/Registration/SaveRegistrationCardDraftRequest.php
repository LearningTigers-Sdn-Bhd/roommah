<?php

declare(strict_types=1);

namespace App\Http\Requests\Registration;

use App\Data\Guests\IdentityDocumentInputData;
use App\Data\Registration\RegistrationCardDraftData;
use App\Enums\Guests\IdentityDocumentType;
use App\Models\Registration\RegistrationCard;
use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class SaveRegistrationCardDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'vehicle_plate' => Input::optionalText($this->input('vehicle_plate')),
            'remarks' => Input::optionalText($this->input('remarks')),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $card = $this->card();
        $card->loadMissing('unitGuest');

        return [
            'identity_document_id' => [
                'nullable',
                'integer',
                Rule::exists('guest_identity_documents', 'id')
                    ->where('property_id', $card->property_id)
                    ->where('guest_id', $card->unitGuest->guest_id),
            ],
            'identity' => ['nullable', 'array'],
            'identity.type' => ['required_with:identity', 'string', Rule::enum(IdentityDocumentType::class)],
            'identity.number' => ['required_with:identity', 'string', 'max:50'],
            'identity.issuing_country_code' => ['nullable', 'string', 'size:2'],
            'identity.expires_on' => ['nullable', 'date'],
            'vehicle_plate' => ['nullable', 'string', 'max:20'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function toDraftData(): RegistrationCardDraftData
    {
        $validated = $this->validated();
        $identityInput = null;

        if (is_array($validated['identity'] ?? null)) {
            $identityInput = new IdentityDocumentInputData(
                type: IdentityDocumentType::from((string) $validated['identity']['type']),
                number: (string) $validated['identity']['number'],
                issuingCountryCode: is_string($validated['identity']['issuing_country_code'] ?? null)
                    ? strtoupper($validated['identity']['issuing_country_code'])
                    : null,
                expiresOn: is_string($validated['identity']['expires_on'] ?? null)
                    ? $validated['identity']['expires_on']
                    : null,
            );
        }

        return new RegistrationCardDraftData(
            identityDocumentId: isset($validated['identity_document_id']) ? (int) $validated['identity_document_id'] : null,
            identity: $identityInput,
            vehiclePlate: is_string($validated['vehicle_plate'] ?? null) ? $validated['vehicle_plate'] : null,
            remarks: is_string($validated['remarks'] ?? null) ? $validated['remarks'] : null,
        );
    }

    private function card(): RegistrationCard
    {
        $card = $this->route('registrationCard');

        if (! $card instanceof RegistrationCard) {
            throw new LogicException('The registrationCard route binding is missing.');
        }

        return $card;
    }
}

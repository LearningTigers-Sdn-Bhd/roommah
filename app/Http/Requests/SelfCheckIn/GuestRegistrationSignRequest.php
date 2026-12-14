<?php

declare(strict_types=1);

namespace App\Http\Requests\SelfCheckIn;

use App\Enums\Property\Locale;
use App\Services\Registration\SignatureValidator;
use App\Services\Registration\TermsRenderer;
use Illuminate\Validation\Rule;

final class GuestRegistrationSignRequest extends GuestRegistrationRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'locale' => ['required', 'string', Rule::enum(Locale::class)],
            'expected_terms_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'consent' => ['required', 'accepted'],
            'ticks' => ['sometimes', 'array', 'list', 'max:'.TermsRenderer::MAX_CHECKLIST_ITEMS],
            'ticks.*' => ['integer', 'distinct', 'min:0', 'max:'.(TermsRenderer::MAX_CHECKLIST_ITEMS - 1)],
            'signature' => ['required', 'string', 'max:'.(SignatureValidator::MAX_ENCODED_CHARS + strlen(SignatureValidator::PNG_PREFIX))],
            'signer_name' => ['required', 'string', 'max:150'],
            'marketing_consent' => ['sometimes', 'boolean'],
            'identity_document_id' => ['missing'],
        ];
    }
}

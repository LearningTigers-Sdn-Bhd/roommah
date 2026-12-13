<?php

declare(strict_types=1);

namespace App\Http\Requests\Registration;

use App\Enums\Property\Locale;
use App\Models\Registration\TermsDocument;
use App\Services\Registration\TermsRenderer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class PublishRegistrationTermsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(TermsRenderer $renderer): array
    {
        $kind = $this->termsDocument()->kind;

        return [
            'locale' => ['required', 'string', Rule::enum(Locale::class)],
            'body' => [
                'bail',
                'required',
                'string',
                'max:30000',
                function (string $attribute, mixed $value, Closure $fail) use ($renderer, $kind): void {
                    if (! is_string($value)) {
                        return;
                    }

                    foreach ($renderer->bodyErrors($value, $kind) as $error) {
                        $fail($error);
                    }
                },
            ],
        ];
    }

    public function locale(): Locale
    {
        return Locale::from((string) $this->validated('locale'));
    }

    private function termsDocument(): TermsDocument
    {
        $document = $this->route('termsDocument');

        if (! $document instanceof TermsDocument) {
            throw new LogicException('The termsDocument route binding is missing.');
        }

        return $document;
    }
}

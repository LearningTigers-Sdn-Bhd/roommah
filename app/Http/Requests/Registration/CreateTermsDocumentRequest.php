<?php

declare(strict_types=1);

namespace App\Http\Requests\Registration;

use App\Enums\Registration\TermsDocumentKind;
use App\Enums\Registration\TermsPreset;
use App\Models\Property\Property;
use App\Models\Registration\TermsDocument;
use App\Support\Input;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class CreateTermsDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Input::text($this->input('name')),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->property();

        return [
            'preset' => ['required', 'string', Rule::enum(TermsPreset::class)],
            'name' => [
                'bail',
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $taken = TermsDocument::query()
                        ->where('property_id', $property->id)
                        ->ofKind(TermsDocumentKind::RegistrationTerms)
                        ->whereRaw('lower(name) = ?', [mb_strtolower($value)])
                        ->exists();

                    if ($taken) {
                        $fail(__('Another terms document already uses this name.'));
                    }
                },
            ],
        ];
    }

    public function preset(): TermsPreset
    {
        return TermsPreset::from((string) $this->validated('preset'));
    }

    private function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }
}

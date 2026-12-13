<?php

declare(strict_types=1);

namespace App\Http\Requests\Registration;

use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Enums\Registration\RegistrationCardHeader;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveRegistrationCardFieldsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'fields' => ['required', 'array:'.implode(',', array_column(RegistrationCardField::cases(), 'value'))],
        ];

        foreach (RegistrationCardField::cases() as $field) {
            $rules["fields.{$field->value}"] = [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (FieldVisibility $visibility): string => $visibility->value,
                    $field->allowedVisibilities(),
                )),
            ];
        }

        $rules['order'] = ['required', 'array', 'size:'.count(RegistrationCardField::cases())];
        $rules['order.*'] = ['required', 'string', 'distinct', Rule::enum(RegistrationCardField::class)];
        $rules['header'] = ['required', 'string', Rule::enum(RegistrationCardHeader::class)];

        return $rules;
    }

    public function cardHeader(): RegistrationCardHeader
    {
        return RegistrationCardHeader::from((string) $this->validated('header'));
    }

    /**
     * @return list<RegistrationCardField>
     */
    public function order(): array
    {
        /** @var list<string> $order */
        $order = array_values($this->validated('order'));

        return array_map(
            static fn (string $field): RegistrationCardField => RegistrationCardField::from($field),
            $order,
        );
    }

    /**
     * @return array<string, FieldVisibility>
     */
    public function visibilities(): array
    {
        /** @var array<string, string> $fields */
        $fields = $this->validated('fields');

        return array_map(
            static fn (string $visibility): FieldVisibility => FieldVisibility::from($visibility),
            $fields,
        );
    }
}

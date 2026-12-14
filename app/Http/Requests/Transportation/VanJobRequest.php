<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use App\Actions\Transportation\VanJob;
use App\Enums\Transportation\RunJobType;
use App\Models\Property\Property;
use App\Models\Transportation\TransportRun;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

final class VanJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        $run = $this->route('run');
        if ($run instanceof TransportRun) {
            VanJob::ensureScoped($this->property(), $run);
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => $this->isMethod('POST') ? ['required', 'date_format:Y-m-d'] : ['exclude'],
            'job_type' => ['required', Rule::enum(RunJobType::class)],
            'leaves_at' => ['required', 'date_format:H:i'],
            'vehicle_id' => ['nullable', 'integer'],
            'driver_id' => ['nullable', 'integer'],
            'guide_id' => ['nullable', 'integer'],
            'note' => ['required_if:job_type,other', 'nullable', 'string', 'max:500'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->hasAny(['driver_id', 'guide_id']) && $this->filled(['driver_id', 'guide_id'])
                && $this->integer('driver_id') === $this->integer('guide_id')) {
                $validator->errors()->add('guide_id', __('Pick a different guide from the driver.'));
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['note.required_if' => __('Say what the job is.')];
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

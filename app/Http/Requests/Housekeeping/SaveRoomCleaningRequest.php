<?php

declare(strict_types=1);

namespace App\Http\Requests\Housekeeping;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SaveRoomCleaningRequest extends FormRequest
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
        return [
            'housekeeper_id' => ['required', 'integer', 'min:1'],
            'started_at' => ['required', 'date'],
            'finished_at' => ['nullable', 'date'],
        ];
    }

    private function timeZone(): string
    {
        $property = $this->route('property');
        abort_unless($property instanceof Property, 404);

        return $property->settings()->firstOrFail()->time_zone;
    }

    public function startedAt(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('started_at'), $this->timeZone())->utc();
    }

    public function finishedAt(): ?CarbonImmutable
    {
        $val = $this->validated('finished_at');

        return is_string($val) && $val !== '' ? CarbonImmutable::parse($val, $this->timeZone())->utc() : null;
    }
}

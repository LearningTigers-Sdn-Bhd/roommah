<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class EndRoomOwnerContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['ends_on' => ['required', 'date_format:Y-m-d']];
    }

    public function endsOn(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->validated('ends_on'));
    }
}

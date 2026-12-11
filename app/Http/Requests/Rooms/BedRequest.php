<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class BedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['label' => Input::text($this->input('label'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $room = $this->route('room');
        $room = $room instanceof Room ? $room : null;
        $current = $this->route('bed');
        $current = $current instanceof Bed ? $current : null;

        return [
            'label' => [
                'bail', 'required', 'string', 'max:30',
                function (string $attribute, mixed $value, Closure $fail) use ($room, $current): void {
                    $taken = Bed::query()
                        ->where('room_id', $room?->id)
                        ->active()
                        ->whereRaw('lower(label) = ?', [mb_strtolower((string) $value)])
                        ->when($current instanceof Bed, static fn ($query) => $query->whereKeyNot($current->id))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another active bed in this room already uses this label. Use a different label.'));
                    }
                },
            ],
        ];
    }
}

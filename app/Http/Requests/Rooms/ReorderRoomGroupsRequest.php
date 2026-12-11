<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use Illuminate\Foundation\Http\FormRequest;

final class ReorderRoomGroupsRequest extends FormRequest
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
        return [
            'order' => ['present', 'list'],
            'order.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return list<int>
     */
    public function orderedIds(): array
    {
        /** @var list<int|string> $order */
        $order = $this->validated('order') ?? [];

        return array_map(intval(...), $order);
    }
}

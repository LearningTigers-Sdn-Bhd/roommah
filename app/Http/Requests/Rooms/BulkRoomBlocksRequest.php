<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Models\Property\Property;
use App\Models\Rooms\RoomBlock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * The ticked blocks for a bulk end or cancel.
 */
class BulkRoomBlocksRequest extends FormRequest
{
    public const int MAX_BLOCKS = 200;

    /** @var Collection<int, RoomBlock> */
    private Collection $resolvedBlocks;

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
            'block_ids' => ['bail', 'required', 'list', 'min:1', 'max:'.self::MAX_BLOCKS],
            'block_ids.*' => ['bail', 'integer', 'regex:/\A[1-9][0-9]{0,17}\z/', 'distinct'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [$this->validateBlocks(...)];
    }

    /** @return Collection<int, RoomBlock> */
    public function blocks(): Collection
    {
        return $this->resolvedBlocks;
    }

    private function validateBlocks(Validator $validator): void
    {
        if ($validator->errors()->has('block_ids') || $validator->errors()->has('block_ids.*')) {
            return;
        }

        $ids = array_map(intval(...), (array) $validator->getData()['block_ids']);

        $this->resolvedBlocks = $this->property()->roomBlocks()
            ->whereIn('id', $ids)
            ->with(['room:id,number', 'bed:id,label'])
            ->orderBy('id')
            ->get();

        abort_if($this->resolvedBlocks->count() !== count($ids), 404);

        $this->validateSelection($validator);
    }

    protected function validateSelection(Validator $validator): void {}

    protected function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }
}

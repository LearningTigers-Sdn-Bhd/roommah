<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\ArchiveBed;
use App\Actions\Rooms\CreateBed;
use App\Actions\Rooms\GenerateBeds;
use App\Actions\Rooms\RestoreBed;
use App\Actions\Rooms\UpdateBed;
use App\Enums\Rooms\SellUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\BedRequest;
use App\Http\Requests\Rooms\GenerateBedsRequest;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class BedController extends Controller
{
    public function store(BedRequest $request, Property $property, Room $room, CreateBed $createBed): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $bed = $createBed($property, $actor, $room, $request->validated());

        Toast::success(__('Bed :label created.', ['label' => $bed->label]));

        return $this->back($property);
    }

    public function update(BedRequest $request, Property $property, Room $room, Bed $bed, UpdateBed $updateBed): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $updateBed($property, $actor, $room, $bed, $request->validated());

        Toast::success(__('Bed :label saved.', ['label' => $request->validated('label')]));

        return $this->back($property);
    }

    public function archive(Request $request, Property $property, Room $room, Bed $bed, ArchiveBed $archiveBed): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $archiveBed($property, $actor, $room, $bed);

        Toast::success(__('Bed :label archived.', ['label' => $bed->label]));

        return $this->back($property);
    }

    public function restore(Request $request, Property $property, Room $room, Bed $bed, RestoreBed $restoreBed): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $restoreBed($property, $actor, $room, $bed);

        Toast::success(__('Bed :label restored.', ['label' => $bed->label]));

        return $this->back($property);
    }

    /**
     * Add beds to the picked dorm rooms. Without a pick, every active dorm room that has no active
     * bed.
     */
    public function generate(GenerateBedsRequest $request, Property $property, GenerateBeds $generateBeds): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var list<int>|null $roomIds */
        $roomIds = $request->validated('room_ids');

        $roomIds ??= $property->rooms()
            ->active()
            ->whereHas('roomType', static fn ($query) => $query->where('sell_unit', SellUnit::Bed->value))
            ->whereDoesntHave('beds', static fn ($query) => $query->active())
            ->pluck('id')
            ->map(intval(...))
            ->all();

        $created = $generateBeds(
            $property,
            $actor,
            array_values($roomIds),
            (int) $request->validated('count'),
            $request->validated('prefix'),
        );

        if ($created === 0) {
            Toast::error(__('No beds added. Every dorm room already has beds.'));
        } else {
            Toast::success(trans_choice('{1} :count bed added.|[2,*] :count beds added.', $created, ['count' => $created]));
        }

        return $this->back($property);
    }

    private function back(Property $property): RedirectResponse
    {
        return back(fallback: route('rooms.rooms.index', ['property' => $property->code]));
    }
}

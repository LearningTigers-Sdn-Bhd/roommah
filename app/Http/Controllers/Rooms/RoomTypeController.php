<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\ArchiveRoomType;
use App\Actions\Rooms\CreateRoomType;
use App\Actions\Rooms\ReorderRoomTypes;
use App\Actions\Rooms\RestoreRoomType;
use App\Actions\Rooms\UpdateRoomType;
use App\Data\Platform\AmenityPickerData;
use App\Data\Rooms\RoomTypeData;
use App\Data\Rooms\RoomTypePhotoData;
use App\Enums\Platform\AmenityType;
use App\Enums\Rooms\SellUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\ReorderRoomTypesRequest;
use App\Http\Requests\Rooms\RoomTypeRequest;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class RoomTypeController extends Controller
{
    /**
     * Active room types in display order, then archived ones. The list is bounded, so it loads once.
     */
    public function index(Request $request, Property $property): Response
    {
        $roomTypes = $property->roomTypes()
            ->orderByRaw('archived_at IS NOT NULL')
            ->ordered()
            ->get()
            ->map(static fn (RoomType $roomType): RoomTypeData => RoomTypeData::fromRoomType($roomType))
            ->values()
            ->all();

        return Inertia::render('rooms/room-types/index', [
            'roomTypes' => $roomTypes,
            'sellUnits' => SellUnit::options(),
            'bedsOn' => in_array(SellUnit::Bed, SellUnit::availableFor($property), true),
            'canManage' => $request->user()?->can('rooms.manage') ?? false,
        ]);
    }

    public function store(RoomTypeRequest $request, Property $property, CreateRoomType $createRoomType): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $roomType = $createRoomType($property, $actor, $request->validated());

        Toast::success(__(':name created.', ['name' => $roomType->name]));

        return to_route('rooms.room-types.edit', ['property' => $property->code, 'roomType' => $roomType->id]);
    }

    public function edit(Request $request, Property $property, RoomType $roomType): Response
    {
        $photos = $roomType->getMedia(RoomType::PHOTOS)
            ->map(static fn (Media $media): RoomTypePhotoData => RoomTypePhotoData::fromMedia(
                $media,
                route('rooms.room-types.photos.show', [
                    'property' => $property->code,
                    'roomType' => $roomType->id,
                    'photo' => $media->id,
                ]),
            ))
            ->values()
            ->all();

        return Inertia::render('rooms/room-types/edit', [
            'roomType' => RoomTypeData::fromRoomType($roomType),
            'photos' => $photos,
            'amenities' => AmenityPickerData::forType(AmenityType::Room, $roomType->amenities()->get()),
            'photoLimit' => RoomType::PHOTO_LIMIT,
            'photoMaxKb' => RoomType::PHOTO_MAX_KB,
            'sellUnits' => SellUnit::options(),
            'bedsOn' => in_array(SellUnit::Bed, SellUnit::availableFor($property), true),
            'canManage' => $request->user()?->can('rooms.manage') ?? false,
        ]);
    }

    public function update(
        RoomTypeRequest $request,
        Property $property,
        RoomType $roomType,
        UpdateRoomType $updateRoomType,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $updateRoomType($actor, $roomType, $request->validated());

        Toast::success(__(':name saved.', ['name' => $roomType->refresh()->name]));

        return to_route('rooms.room-types.edit', ['property' => $property->code, 'roomType' => $roomType->id]);
    }

    public function reorder(
        ReorderRoomTypesRequest $request,
        Property $property,
        ReorderRoomTypes $reorderRoomTypes,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{order: list<int>} $validated */
        $validated = $request->validated();

        $reorderRoomTypes($property, $actor, array_map(intval(...), $validated['order']));
        Toast::success(__('Room type order saved.'));

        return to_route('rooms.room-types.index', ['property' => $property->code]);
    }

    public function archive(
        Request $request,
        Property $property,
        RoomType $roomType,
        ArchiveRoomType $archiveRoomType,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $archiveRoomType($property, $actor, $roomType);
        Toast::success(__(':name archived.', ['name' => $roomType->name]));

        return back(fallback: route('rooms.room-types.index', ['property' => $property->code]));
    }

    public function restore(
        Request $request,
        Property $property,
        RoomType $roomType,
        RestoreRoomType $restoreRoomType,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $restoreRoomType($property, $actor, $roomType);
        Toast::success(__(':name restored.', ['name' => $roomType->name]));

        return back(fallback: route('rooms.room-types.index', ['property' => $property->code]));
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guests;

use App\Actions\Guests\AddGuestNote;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\GuestNoteRequest;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class GuestNoteController extends Controller
{
    public function store(GuestNoteRequest $request, Property $property, Guest $guest, AddGuestNote $addGuestNote): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($addGuestNote($user, $guest, (string) $request->validated('body')) !== null) {
            Toast::success(__('Note added.'));
        } else {
            Toast::error(__(':name cannot be edited.', ['name' => $guest->full_name]));
        }

        return to_route('guests.notes.index', ['property' => $property, 'guest' => $guest]);
    }
}

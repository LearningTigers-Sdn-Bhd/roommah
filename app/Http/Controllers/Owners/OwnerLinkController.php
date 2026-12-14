<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Actions\Owners\AcceptUnitOwnerLink;
use App\Actions\Owners\DeclineUnitOwnerLink;
use App\Http\Controllers\Controller;
use App\Models\Owners\UnitOwnerUser;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class OwnerLinkController extends Controller
{
    public function accept(Request $request, string $link, AcceptUnitOwnerLink $accept): RedirectResponse
    {
        $accept($this->user($request), $this->own($request, $link));

        Toast::success(__('You can now see your units and statements.'));

        return to_route('owner.index');
    }

    public function decline(Request $request, string $link, DeclineUnitOwnerLink $decline): RedirectResponse
    {
        $decline($this->user($request), $this->own($request, $link));

        Toast::info(__('Invitation declined.'));

        return to_route('owner.index');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_unit_owner, 404);

        return $user;
    }

    /**
     * Another login's link answers 404, as does a malformed id.
     */
    private function own(Request $request, string $link): UnitOwnerUser
    {
        return UnitOwnerUser::query()->where('user_id', $this->user($request)->id)->findOrFail($link);
    }
}

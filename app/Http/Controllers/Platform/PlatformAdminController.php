<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Actions\Platform\InvitePlatformAdmin;
use App\Actions\Platform\RemovePlatformAdmin;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\InvitePlatformAdminRequest;
use App\Models\User;
use App\Services\Platform\AdminDirectory;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformAdminController extends Controller
{
    public function index(AdminDirectory $directory): Response
    {
        return Inertia::render('admin/admins/index', [
            'admins' => $directory->list(),
        ]);
    }

    public function store(InvitePlatformAdminRequest $request, InvitePlatformAdmin $invite): RedirectResponse
    {
        $validated = $request->validated();

        $admin = $invite((string) $validated['name'], (string) $validated['email']);

        Toast::success(__('Platform admin invited. A password setup link was emailed to :email.', ['email' => $admin->email]));

        return to_route('admin.admins.index');
    }

    public function destroy(Request $request, User $user, RemovePlatformAdmin $remove): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $remove($actor, $user);

        Toast::success(__('Platform admin access removed for :email.', ['email' => $user->email]));

        return to_route('admin.admins.index');
    }
}

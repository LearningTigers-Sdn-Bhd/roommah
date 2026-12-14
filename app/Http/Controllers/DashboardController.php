<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The landing page after sign-in. An owner login has no staff dashboard, so it goes to its own portal.
 */
final class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        return $user instanceof User && $user->is_unit_owner
            ? to_route('owner.index')
            : Inertia::render('dashboard');
    }
}

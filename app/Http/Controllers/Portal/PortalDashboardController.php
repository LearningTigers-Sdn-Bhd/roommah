<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Portal\PortalProperties;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The portal entry: invitations and linked properties. Sign-in always lands here.
 */
final class PortalDashboardController extends Controller
{
    public function index(Request $request, PortalProperties $properties): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('portal/dashboard', [
            'invitations' => $properties->invitations($user),
            'properties' => $properties->properties($user),
        ]);
    }

    public function properties(Request $request, PortalProperties $properties): Response
    {
        return Inertia::render('portal/properties', [
            'properties' => $properties->properties($request->user()),
        ]);
    }
}

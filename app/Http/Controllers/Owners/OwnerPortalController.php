<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Http\Controllers\Controller;
use App\Models\Owners\UnitOwnerUser;
use App\Services\Owners\OwnerStatementDirectory;
use App\Services\Owners\UnitOwnerScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The base of every owner portal page. The owner always comes from the active link that `EnsureUnitOwnerAccess` found
 * for the signed-in login, never from the URL or the request body.
 */
abstract class OwnerPortalController extends Controller
{
    protected function link(Request $request): UnitOwnerUser
    {
        $link = $request->attributes->get('unitOwnerLink');
        abort_unless($link instanceof UnitOwnerUser, 404);

        return $link;
    }

    protected function scope(Request $request): UnitOwnerScope
    {
        return UnitOwnerScope::forOwner($this->link($request)->unitOwner);
    }

    protected function showAmounts(Request $request): bool
    {
        return $this->link($request)->property->settings->unit_owner_show_amounts;
    }

    protected function today(Request $request, OwnerStatementDirectory $directory): CarbonImmutable
    {
        return $directory->businessDate($this->link($request)->property);
    }
}

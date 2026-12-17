<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Staff\RememberWorkspace;
use App\Models\Property\PropertyGroup;
use App\Models\User;
use App\Services\Group\GroupAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureGroupAccess
{
    public const string SCOPE = 'groupScope';

    public function __construct(
        private readonly GroupAccess $access,
        private readonly RememberWorkspace $rememberWorkspace,
    ) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $group = $request->route('propertyGroup');
        $actor = $request->user();
        abort_unless($group instanceof PropertyGroup && $actor instanceof User, 404);
        $scope = $this->access->forGroup($actor, $group);
        abort_if($scope === null, 404);
        $request->attributes->set(self::SCOPE, $scope);
        ($this->rememberWorkspace)($request, $actor, ['last_property_group_id' => $group->id]);

        $team = getPermissionsTeamId();
        setPermissionsTeamId(null);
        $actor->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $next($request);
        } finally {
            setPermissionsTeamId($team);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}

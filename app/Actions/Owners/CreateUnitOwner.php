<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Exceptions\ActionRefused;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class CreateUnitOwner
{
    public function __construct(
        private readonly LogOwnerEvent $log,
        private readonly SetUnitOwnerLogin $setLogin,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated owner details of one kind.
     */
    public function __invoke(Property $property, User $actor, array $attributes, ?string $loginEmail = null): UnitOwner
    {
        try {
            return DB::transaction(function () use ($property, $actor, $attributes, $loginEmail): UnitOwner {
                $owner = new UnitOwner($attributes);
                $owner->property_id = $property->id;
                $owner->save();

                ($this->log)($owner, $actor, $property->id, 'unit-owner.created', 'Unit owner created', ['kind' => $owner->kind->value]);

                // A refused login rolls the new owner back.
                ($this->setLogin)($actor, $owner, $loginEmail);

                return $owner;
            });
        } catch (QueryException $exception) {
            throw $this->duplicateName($exception);
        }
    }

    private function duplicateName(QueryException $exception): ActionRefused|QueryException
    {
        return ($exception->errorInfo[0] ?? null) === '23505'
            ? ActionRefused::because(__('A unit owner with this name already exists. Use a different name.'), 'unit_owner_name_taken')
            : $exception;
    }
}

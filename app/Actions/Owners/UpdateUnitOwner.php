<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Exceptions\ActionRefused;
use App\Models\Owners\UnitOwner;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class UpdateUnitOwner
{
    public function __construct(
        private readonly LogOwnerEvent $log,
        private readonly SetUnitOwnerLogin $setLogin,
    ) {}

    /**
     * Saves the details. Returns false and logs nothing when no field changed. The log names the fields, never the
     * values, because identity numbers are among them.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(User $actor, UnitOwner $unitOwner, array $attributes, ?string $loginEmail): bool
    {
        try {
            return DB::transaction(function () use ($actor, $unitOwner, $attributes, $loginEmail): bool {
                $owner = UnitOwner::query()->where('property_id', $unitOwner->property_id)->lockForUpdate()->findOrFail($unitOwner->id);

                if ($owner->archived_at !== null) {
                    throw ActionRefused::because(__('This unit owner is archived and cannot be edited.'), 'unit_owner_archived');
                }

                $owner->fill($attributes);
                $fields = array_keys($owner->getDirty());

                if ($fields !== []) {
                    $owner->save();
                    ($this->log)($owner, $actor, $owner->property_id, 'unit-owner.updated', 'Unit owner updated', ['fields' => $fields]);
                }

                $loginChanged = ($this->setLogin)($actor, $owner, $loginEmail);

                return $fields !== [] || $loginChanged;
            });
        } catch (QueryException $exception) {
            throw ($exception->errorInfo[0] ?? null) === '23505'
                ? ActionRefused::because(__('A unit owner with this name already exists. Use a different name.'), 'unit_owner_name_taken')
                : $exception;
        }
    }
}

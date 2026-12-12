<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationView;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates, updates, and deletes property-scoped saved reservation list views.
 */
final class SaveReservationView
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(User $actor, Property $property, array $attributes): ReservationView
    {
        return DB::transaction(function () use ($actor, $property, $attributes): ReservationView {
            $this->assertUniqueName($property, (string) $attributes['name']);

            $nextPosition = (int) ReservationView::query()->where('property_id', $property->id)->max('position') + 1;
            $view = new ReservationView([
                ...$attributes,
                'position' => $attributes['position'] ?? max(5, $nextPosition),
            ]);
            $view->property_id = $property->id;
            $view->save();

            $this->log($actor, $property, $view, 'reservation_view.created', 'Reservation view created');

            return $view;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $actor, Property $property, ReservationView $view, array $attributes): ReservationView
    {
        return DB::transaction(function () use ($actor, $property, $view, $attributes): ReservationView {
            $locked = ReservationView::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($view->id);

            if (isset($attributes['name'])) {
                $this->assertUniqueName($property, (string) $attributes['name'], $locked->id);
            }

            $locked->fill($attributes);
            $locked->save();

            $this->log($actor, $property, $locked, 'reservation_view.updated', 'Reservation view updated');

            return $locked;
        });
    }

    public function delete(User $actor, Property $property, ReservationView $view): void
    {
        DB::transaction(function () use ($actor, $property, $view): void {
            $locked = ReservationView::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($view->id);

            if ($locked->builtin_key !== null) {
                throw ActionRefused::because('Built-in views cannot be deleted. Hide the view instead.', 'builtin_view_cannot_delete');
            }

            $this->log($actor, $property, $locked, 'reservation_view.deleted', 'Reservation view deleted');
            $locked->delete();
        });
    }

    private function assertUniqueName(Property $property, string $name, ?int $ignoreId = null): void
    {
        $exists = ReservationView::query()
            ->where('property_id', $property->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($ignoreId !== null, static fn ($q) => $q->where('id', '<>', $ignoreId))
            ->exists();

        if ($exists) {
            throw ActionRefused::because('A saved view with this name already exists. Choose a different name.', 'view_name_taken');
        }
    }

    private function log(User $actor, Property $property, ReservationView $view, string $event, string $description): void
    {
        activity()
            ->performedOn($view)
            ->causedBy($actor)
            ->event($event)
            ->withProperties(['property_id' => $property->id, 'view_id' => $view->id])
            ->tap(static function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })
            ->log($description);
    }
}

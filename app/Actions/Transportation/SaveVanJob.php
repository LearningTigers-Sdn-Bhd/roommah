<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\TransportVehicle;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveVanJob
{
    public function __construct(private readonly VanJob $jobs) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, Property $property, array $input, ?TransportRun $run = null): void
    {
        DB::transaction(function () use ($actor, $property, $input, $run): void {
            $isNew = $run === null;
            $run = $isNew ? new TransportRun : $this->jobs->lock($property, $run);
            $date = $isNew ? (string) $input['date'] : $run->date->toDateString();
            $this->jobs->ensureEditable($property, $date, $run);

            if ($isNew) {
                $run->property_id = $property->id;
                $run->mode = TransportMode::Road;
                $run->kind = RunKind::Job;
                $run->setAttribute('date', $date);
            }

            $this->validatePicks($property, $input);
            $driver = $input['driver_id'] ?? null;
            $guide = $input['guide_id'] ?? null;
            $run->fill([
                'job_type' => $input['job_type'],
                'leaves_at' => $input['leaves_at'],
                'vehicle_id' => $input['vehicle_id'] ?? null,
                'note' => $input['note'] ?? null,
            ])->save();

            $crew = [];
            if ($driver !== null) {
                $crew[(int) $driver] = ['property_id' => $property->id, 'in_charge' => true];
            }
            if ($guide !== null) {
                $crew[(int) $guide] = ['property_id' => $property->id, 'in_charge' => false];
            }
            $run->crew()->newPivotQuery()->where('in_charge', true)->update(['in_charge' => false]);
            $run->crew()->sync($crew);

            $this->jobs->log($actor, $property, $run, 'van_job.saved', $isNew ? 'Van job added' : 'Van job changed', [
                'added' => $isNew,
                'leaves_at' => $input['leaves_at'],
                'vehicle_id' => $run->vehicle_id,
                'driver_id' => $driver === null ? null : (int) $driver,
                'guide_id' => $guide === null ? null : (int) $guide,
                'note' => $run->note,
            ]);
        });
    }

    /** @param array<string, mixed> $input */
    private function validatePicks(Property $property, array $input): void
    {
        $errors = [];
        $vehicle = $input['vehicle_id'] ?? null;
        if ($vehicle !== null && ! TransportVehicle::query()->where('property_id', $property->id)
            ->where('mode', TransportMode::Road)->where('active', true)->whereKey($vehicle)->sharedLock()->first(['id'])) {
            $errors['vehicle_id'] = __('Pick an available van.');
        }

        $crew = array_filter([
            'driver_id' => $input['driver_id'] ?? null,
            'guide_id' => $input['guide_id'] ?? null,
        ], static fn (mixed $id): bool => $id !== null);
        if ($crew !== []) {
            $available = TransportCrewMember::query()->where('property_id', $property->id)->where('active', true)
                ->whereKey(array_values($crew))->orderBy('id')->sharedLock()->pluck('id')->all();
            foreach ($crew as $field => $id) {
                if (! in_array((int) $id, $available, true)) {
                    $errors[$field] = $field === 'driver_id' ? __('Pick an available driver.') : __('Pick an available guide.');
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}

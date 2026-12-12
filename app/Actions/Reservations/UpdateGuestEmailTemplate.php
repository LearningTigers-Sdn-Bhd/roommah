<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\GuestEmailKey;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\PropertyGuestEmail;
use App\Models\User;
use App\Services\Reservations\GuestEmailTemplates;
use Illuminate\Support\Facades\DB;

/**
 * Updates or resets property-scoped guest email template overrides behind settings.manage.
 */
final class UpdateGuestEmailTemplate
{
    public function __construct(private GuestEmailTemplates $templates) {}

    public function save(User $actor, Property $property, GuestEmailKey $key, string $subject, string $body): PropertyGuestEmail
    {
        $this->templates->validatePlaceholders($key, $subject, $body);

        return DB::transaction(function () use ($actor, $property, $key, $subject, $body): PropertyGuestEmail {
            $row = PropertyGuestEmail::query()
                ->where('property_id', $property->id)
                ->where('email', $key->value)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                $row = new PropertyGuestEmail;
                $row->property_id = $property->id;
                $row->email = $key;
            }

            $row->subject = trim($subject);
            $row->body = trim($body);
            $row->save();

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('guest_email.updated')
                ->withProperties(['property_id' => $property->id, 'email' => $key->value])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Guest email template updated');

            return $row;
        });
    }

    public function reset(User $actor, Property $property, GuestEmailKey $key): void
    {
        DB::transaction(function () use ($actor, $property, $key): void {
            PropertyGuestEmail::query()
                ->where('property_id', $property->id)
                ->where('email', $key->value)
                ->delete();

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('guest_email.reset')
                ->withProperties(['property_id' => $property->id, 'email' => $key->value])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Guest email template reset to default');
        });
    }
}

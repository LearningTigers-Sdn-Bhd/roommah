<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Property\PropertyType;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoHotel;
use Database\Seeders\Demo\DemoStays;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use LogicException;

/**
 * Three demo hotels, each with its own Owner, and one platform admin who belongs to none of them.
 * Running it again moves older demo hotels off the admin.
 * Run it with `php artisan db:seed --class=DemoSeeder`.
 *
 * @phpstan-type Hotel array{name: string, owner: string, type: PropertyType, city: string, state_code: string, rooms: list<array{name: string, adults: int, price: string, numbers: list<string>}>}
 */
final class DemoSeeder extends Seeder
{
    private const int HISTORY_DAYS = 7;

    public function run(DemoHotel $hotel, DemoStays $stays): void
    {
        if (app()->isProduction()) {
            throw new LogicException('Demo data is not allowed in production.');
        }

        $admin = $this->admin();
        $clock = Carbon::getTestNow();
        $now = CarbonImmutable::now();
        $drivers = ['queue.default' => config('queue.default'), 'mail.default' => config('mail.default')];

        // Side effects run here, on the demo clock, and no demo email leaves the machine.
        config(['queue.default' => 'sync', 'mail.default' => 'array']);

        try {
            foreach ($this->hotels() as $data) {
                $existing = Property::query()->where('name', $data['name'])->first();
                if ($existing !== null) {
                    $hotel->assignOwner($admin, $existing, $data['owner']);
                    $this->command?->warn("{$data['name']} already exists. Only its Owner was checked.");

                    continue;
                }

                Carbon::setTestNow($now->subDays(self::HISTORY_DAYS));
                [$property, $owner] = $hotel->open($admin, $data);
                $stays->run($owner, $property, $now);
                $this->command?->info("{$data['name']} is ready: /p/{$property->code}");
            }
            Carbon::setTestNow($clock);
            if (filled(config('platform.demo_staff_password'))) {
                $this->call(DemoCityStaffSeeder::class);
            }
        } finally {
            Carbon::setTestNow($clock);
            config($drivers);
        }
    }

    private function admin(): User
    {
        /** @var array{email: string, password: string} $login */
        $login = Validator::make((array) config('platform.demo_admin'), [
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', Password::default()],
        ], [
            'email.required' => 'Set DEMO_ADMIN_EMAIL in .env first.',
            'password.required' => 'Set DEMO_ADMIN_PASSWORD in .env first.',
        ])->validate();

        $admin = User::query()->firstOrNew(['email' => Str::lower($login['email'])]);
        $admin->forceFill([
            'name' => $admin->name ?? 'Roommah Admin',
            'password' => $login['password'],
            'email_verified_at' => $admin->email_verified_at ?? now(),
            'is_admin' => true,
        ])->save();

        return $admin;
    }

    /**
     * @return list<Hotel>
     */
    private function hotels(): array
    {
        return [
            [
                'name' => 'Demo City Hotel', 'owner' => 'owner@demo.roommah.test', 'type' => PropertyType::Hotel, 'city' => 'Kota Kinabalu', 'state_code' => 'SBH',
                'rooms' => [
                    ['name' => 'Standard Queen', 'adults' => 2, 'price' => '160.00', 'numbers' => ['101', '102', '103', '104', '105']],
                    ['name' => 'Deluxe Twin', 'adults' => 2, 'price' => '220.00', 'numbers' => ['201', '202', '203', '204']],
                    ['name' => 'Family Suite', 'adults' => 4, 'price' => '380.00', 'numbers' => ['301', '302', '303']],
                ],
            ],
            [
                'name' => 'Demo Beach Resort', 'owner' => 'resort-owner@demo.roommah.test', 'type' => PropertyType::Resort, 'city' => 'Semporna', 'state_code' => 'SBH',
                'rooms' => [
                    ['name' => 'Garden Chalet', 'adults' => 2, 'price' => '320.00', 'numbers' => ['G1', 'G2', 'G3', 'G4']],
                    ['name' => 'Sea View Chalet', 'adults' => 3, 'price' => '450.00', 'numbers' => ['S1', 'S2', 'S3']],
                    ['name' => 'Water Villa', 'adults' => 4, 'price' => '780.00', 'numbers' => ['W1', 'W2']],
                ],
            ],
            [
                'name' => 'Demo Hillside Homestay', 'owner' => 'homestay-owner@demo.roommah.test', 'type' => PropertyType::Homestay, 'city' => 'Kundasang', 'state_code' => 'SBH',
                'rooms' => [
                    ['name' => 'Cosy Double', 'adults' => 2, 'price' => '120.00', 'numbers' => ['A1', 'A2', 'A3']],
                    ['name' => 'Family Cottage', 'adults' => 6, 'price' => '350.00', 'numbers' => ['B1', 'B2']],
                ],
            ],
        ];
    }
}

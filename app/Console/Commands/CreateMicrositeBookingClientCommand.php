<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BookingEngine\BookingClientType;
use App\Models\BookingEngine\BookingClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class CreateMicrositeBookingClientCommand extends Command
{
    protected $signature = 'booking-engine:create-microsite-client {--replace : Replace the current token without losing access to past bookings}';

    protected $description = 'Issue a server-only microsite token and display it once';

    public function handle(): int
    {
        $token = DB::transaction(function (): ?string {
            $client = BookingClient::query()->where('type', BookingClientType::Microsite)->active()->lockForUpdate()->first();

            if ($this->option('replace')) {
                if ($client === null) {
                    return null;
                }
            } else {
                $client ??= BookingClient::query()->createOrFirst(
                    ['type' => BookingClientType::Microsite, 'revoked_at' => null], ['name' => 'Booking microsite'],
                );

                if (! $client->wasRecentlyCreated) {
                    return null;
                }
            }

            $client->tokens()->delete();

            return $client->createToken('Booking microsite', $client->type->abilities(), now()->addYear())->plainTextToken;
        });

        if ($token === null) {
            $this->error($this->option('replace') ? 'No active microsite client. Run without --replace.' : 'A microsite client exists. Use --replace to rotate its token.');

            return self::FAILURE;
        }

        $this->line($token);

        return self::SUCCESS;
    }
}

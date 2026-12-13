<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const array COLUMNS = [
        'room_cleanings' => ['started_at', 'finished_at'],
        'registration_cards' => ['signed_at', 'signing_token_expires_at', 'signing_token_sent_at', 'voided_at'],
        'registration_card_terms' => ['published_at'],
    ];

    public function up(): void
    {
        // Recover the UTC wall times Eloquent wrote without offsets in the connection's time zone.
        $this->convert('timestamp(0) without time zone');
    }

    public function down(): void
    {
        $this->convert('timestamp(0) with time zone');
    }

    private function convert(string $type): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $changes = array_map(
                static fn (string $column): string => "ALTER COLUMN {$column} TYPE {$type} USING {$column} AT TIME ZONE current_setting('TimeZone')",
                $columns,
            );
            DB::statement("ALTER TABLE {$table} ".implode(', ', $changes));
        }
    }
};

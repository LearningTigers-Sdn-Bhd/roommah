<?php

declare(strict_types=1);

use App\Actions\Staff\SyncPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_plan_room_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rate_plan_id')->constrained('rate_plans')->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained('room_types')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['rate_plan_id', 'room_type_id']);
            $table->index('room_type_id');
        });

        $this->backfillBasicRate();

        // Properties created before rates existed must receive the new permissions too.
        app(SyncPermissions::class)();
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_plan_room_types');
    }

    /**
     * Give every existing property without rate plans a "Basic Rate" plan linked to its active room-sold room types.
     */
    private function backfillBasicRate(): void
    {
        $now = now();

        DB::table('properties')->select('id')->orderBy('id')->chunkById(100, static function ($properties) use ($now): void {
            foreach ($properties as $property) {
                if (DB::table('rate_plans')->where('property_id', $property->id)->exists()) {
                    continue;
                }

                $planId = DB::table('rate_plans')->insertGetId([
                    'property_id' => $property->id,
                    'name' => 'Basic Rate',
                    'pricing_basis' => 'per_room',
                    'position' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $roomTypeIds = DB::table('room_types')
                    ->where('property_id', $property->id)
                    ->where('sell_unit', 'room')
                    ->whereNull('archived_at')
                    ->pluck('id');

                foreach ($roomTypeIds as $roomTypeId) {
                    DB::table('rate_plan_room_types')->insert([
                        'rate_plan_id' => $planId,
                        'room_type_id' => $roomTypeId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        });
    }
};

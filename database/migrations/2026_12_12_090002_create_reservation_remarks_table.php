<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_remarks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->text('body');
            $table->timestamps();

            $table->unique(['reservation_id', 'kind']);
            $table->index(['property_id', 'kind']);
        });

        DB::statement('ALTER TABLE reservation_remarks ADD CONSTRAINT reservation_remarks_reservation_property_fk FOREIGN KEY (reservation_id, property_id) REFERENCES reservations (id, property_id) ON DELETE CASCADE');
        DB::statement("ALTER TABLE reservation_remarks ADD CONSTRAINT reservation_remarks_kind_check CHECK (kind IN ('housekeeping', 'dietary', 'package', 'payment'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_remarks');
    }
};

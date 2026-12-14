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
        Schema::create('e_invoice_submission_folios', function (Blueprint $table): void {
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('e_invoice_submission_id');
            $table->foreignId('folio_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('line_number');
            $table->primary(['e_invoice_submission_id', 'folio_id']);
            $table->index(['property_id', 'folio_id']);
            $table->foreign(['e_invoice_submission_id', 'property_id'])->references(['id', 'property_id'])->on('e_invoice_submissions')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE e_invoice_submission_folios ADD CHECK (line_number >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('e_invoice_submission_folios');
    }
};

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
        Schema::table('property_ai_credentials', static function (Blueprint $table): void {
            $table->unsignedBigInteger('monthly_cap_micros')->default(10_000_000);
        });
        Schema::table('ai_turns', static function (Blueprint $table): void {
            $table->string('outcome', 24)->default('answered');
            $table->string('model', 64)->nullable();
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('cached_input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->char('request_key', 64)->nullable();
            $table->char('request_fingerprint', 64)->nullable();
            $table->unique(['property_id', 'request_key']);
            $table->index(['property_id', 'created_at']);
        });
        Schema::create('ai_turn_tools', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ai_turn_id')->constrained()->cascadeOnDelete();
            $table->string('tool', 40);
            $table->boolean('succeeded');
            $table->index('ai_turn_id');
        });
        Schema::create('ai_connections', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index('property_id');
        });

        DB::statement('ALTER TABLE property_ai_credentials ADD CHECK (monthly_cap_micros >= 0)');
        DB::statement('ALTER TABLE ai_turns ADD CHECK (cost_micros >= 0 AND input_tokens >= cached_input_tokens AND cached_input_tokens >= 0 AND output_tokens >= 0)');
        DB::statement('CREATE UNIQUE INDEX ai_connections_one_active ON ai_connections (property_id) WHERE revoked_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_connections');
        Schema::dropIfExists('ai_turn_tools');
        Schema::table('ai_turns', static function (Blueprint $table): void {
            $table->dropUnique(['property_id', 'request_key']);
            $table->dropIndex(['property_id', 'created_at']);
            $table->dropColumn(['outcome', 'model', 'input_tokens', 'cached_input_tokens', 'output_tokens', 'cost_micros', 'request_key', 'request_fingerprint']);
        });
        Schema::table('property_ai_credentials', static function (Blueprint $table): void {
            $table->dropColumn('monthly_cap_micros');
        });
    }
};

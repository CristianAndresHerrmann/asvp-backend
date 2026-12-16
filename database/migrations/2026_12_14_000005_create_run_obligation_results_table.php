<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('run_obligation_results', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('verification_run_id')->constrained('verification_runs')->cascadeOnDelete();
            $table->foreignUuid('run_control_id')->constrained('run_controls')->cascadeOnDelete();
            $table->string('obligation_code', 64);
            $table->string('label', 160);
            $table->unsignedInteger('position');
            $table->jsonb('expected_spec');
            $table->jsonb('observed_value')->nullable();
            $table->string('verdict', 32);
            $table->text('reason')->nullable();
            $table->jsonb('evidence_ids')->default('[]');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('run_obligation_results');
    }
};

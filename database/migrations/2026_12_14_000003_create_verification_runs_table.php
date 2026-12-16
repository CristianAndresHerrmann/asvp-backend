<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignUuid('criterion_version_id')->constrained('criterion_versions')->restrictOnDelete();
            $table->string('repository_id', 160);
            $table->char('commit_sha', 40);
            $table->string('environment_profile', 32)->default('local');
            $table->string('fixture_version', 32);
            $table->string('fixture_data_version', 64);
            $table->string('scenario_key', 64)->default('coupon_sequential');
            $table->string('fixture_variant', 64)->default('control_ok');
            $table->jsonb('selected_controls');
            $table->jsonb('frozen_config');
            $table->string('execution_status', 32)->default('draft')->index();
            $table->string('criterion_verdict', 32)->default('pending')->index();
            $table->text('verdict_reason')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedBigInteger('evidence_total_bytes')->default(0);
            $table->decimal('external_cost_usd', 10, 4)->default(0);
            $table->jsonb('cost_metadata')->nullable();
            $table->timestampTz('queued_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_runs');
    }
};

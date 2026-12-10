<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technical_smoke_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('criterion_code', 64);
            $table->unsignedInteger('criterion_revision');
            $table->jsonb('criterion_expectation');
            $table->string('repository_id', 128);
            $table->string('commit_sha', 40);
            $table->string('fixture_version', 32);
            $table->string('fixture_data_version', 64);
            $table->string('fixture_variant', 32)->default('ok');
            $table->string('execution_status', 32)->default('queued')->index();
            $table->string('criterion_verdict', 32)->default('pending')->index();
            $table->text('verdict_reason')->nullable();
            $table->string('evidence_disk', 32)->default('evidence');
            $table->string('evidence_path', 255)->nullable();
            $table->string('evidence_sha256', 64)->nullable();
            $table->unsignedBigInteger('evidence_size_bytes')->nullable();
            $table->timestampTz('queued_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technical_smoke_runs');
    }
};

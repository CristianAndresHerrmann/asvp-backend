<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('run_evidences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('verification_run_id')->constrained('verification_runs')->cascadeOnDelete();
            $table->foreignUuid('run_control_id')->nullable()->constrained('run_controls')->nullOnDelete();
            $table->string('evidence_code', 32);
            $table->string('title', 160);
            $table->string('origin', 32);
            $table->string('tool_name', 120)->nullable();
            $table->string('scope', 255)->nullable();
            $table->char('reported_commit_sha', 40);
            $table->string('revision_compatibility', 32);
            $table->text('incompatibility_reason')->nullable();
            $table->jsonb('observation_summary');
            $table->string('disk', 32)->default('evidence');
            $table->string('storage_path', 255);
            $table->char('sha256', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->timestampTz('captured_at');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('run_evidences');
    }
};

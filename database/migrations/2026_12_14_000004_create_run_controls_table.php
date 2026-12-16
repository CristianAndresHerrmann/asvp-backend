<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('run_controls', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('verification_run_id')->constrained('verification_runs')->cascadeOnDelete();
            $table->string('control_key', 64);
            $table->string('dimension', 64);
            $table->boolean('planned')->default(true);
            $table->string('coverage_status', 32)->default('not_covered');
            $table->string('control_verdict', 32)->default('pending');
            $table->text('summary')->nullable();
            $table->timestampsTz();

            $table->unique(['verification_run_id', 'control_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('run_controls');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('criterion_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('code', 64);
            $table->unsignedInteger('revision');
            $table->string('source_type', 32);
            $table->string('source_reference', 255)->nullable();
            $table->string('source_revision', 64)->nullable();
            $table->text('source_excerpt')->nullable();
            $table->text('statement_text');
            $table->jsonb('obligations_spec');
            $table->string('confirmed_by', 120)->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->uuid('supersedes_version_id')->nullable();
            $table->timestampsTz();

            $table->unique(['project_id', 'code', 'revision']);
        });

        Schema::table('criterion_versions', function (Blueprint $table): void {
            $table->foreign('supersedes_version_id')
                ->references('id')
                ->on('criterion_versions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('criterion_versions');
    }
};

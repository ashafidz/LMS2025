<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained('assessments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            // in_progress, submitted
            $table->string('status', 16)->default('in_progress');
            $table->timestamp('started_at');
            $table->timestamp('submitted_at')->nullable();
            // student, timer, system
            $table->string('submitted_by', 16)->nullable();
            $table->foreignId('current_part_id')->nullable()->constrained('assessment_parts')->nullOnDelete();
            $table->json('part_deadlines')->nullable();
            $table->json('locked_part_ids')->nullable();
            $table->json('raw_scores')->nullable();
            $table->json('estimated')->nullable();
            $table->decimal('total_points', 7, 2)->nullable();
            $table->decimal('max_points', 7, 2)->nullable();
            // none, pending, ai_done, reviewed, failed
            $table->string('writing_status', 16)->default('none');
            $table->unsignedSmallInteger('tab_violations')->default(0);
            $table->timestamps();

            $table->index(['assessment_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_attempts');
    }
};

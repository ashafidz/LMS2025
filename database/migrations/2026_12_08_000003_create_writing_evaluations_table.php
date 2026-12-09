<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('writing_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('answer_id')->constrained('assessment_answers')->cascadeOnDelete();
            $table->string('source', 16);
            $table->string('status', 16);
            $table->string('provider')->nullable();
            $table->string('model')->nullable();
            $table->string('rubric_version', 16)->nullable();
            $table->string('prompt_version', 16)->nullable();
            $table->json('criteria')->nullable();
            $table->decimal('task_score', 3, 1)->nullable();
            $table->text('feedback')->nullable();
            $table->json('corrections')->nullable();
            $table->unsignedSmallInteger('word_count')->default(0);
            $table->unsignedTinyInteger('tries')->default(0);
            $table->string('error')->nullable();
            $table->mediumText('raw_response')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['answer_id', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('writing_evaluations');
    }
};

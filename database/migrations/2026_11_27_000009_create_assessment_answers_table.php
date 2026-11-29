<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained('assessment_attempts')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('assessment_items');
            $table->json('response')->nullable();
            $table->decimal('points_awarded', 5, 2)->nullable();
            $table->decimal('max_points', 5, 2);
            $table->boolean('is_correct')->nullable();
            $table->decimal('override_points', 5, 2)->nullable();
            $table->foreignId('override_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('override_note')->nullable();
            $table->timestamps();

            $table->unique(['attempt_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_answers');
    }
};

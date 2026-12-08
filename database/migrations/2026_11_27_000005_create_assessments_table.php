<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('profile_key', 40);
            // practice, exam, placement
            $table->string('kind', 16);
            // immediate, after_review
            $table->string('writing_visibility', 16);
            $table->unsignedSmallInteger('max_attempts')->nullable();
            $table->timestamp('available_from')->nullable();
            $table->timestamp('available_to')->nullable();
            $table->boolean('reveal_answers')->default(false);
            $table->boolean('tab_detection')->default(false);
            $table->json('conversion')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessments');
    }
};

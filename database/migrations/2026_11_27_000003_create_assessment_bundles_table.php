<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_bundles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained('question_topics');
            $table->string('catalog_key', 80);
            $table->string('exam', 24);
            $table->string('section', 24);
            $table->string('title');
            $table->text('instructions')->nullable();
            // none, audio, passage, image, audio_image
            $table->string('stimulus_type', 16)->default('none');
            $table->mediumText('passage')->nullable();
            $table->string('audio_path')->nullable();
            $table->unsignedInteger('audio_duration_sec')->nullable();
            $table->string('image_path')->nullable();
            $table->json('pool')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_bundles');
    }
};

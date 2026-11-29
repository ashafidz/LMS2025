<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_audio_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained('assessment_attempts')->cascadeOnDelete();
            $table->foreignId('bundle_id')->constrained('assessment_bundles');
            $table->timestamp('started_at');
            $table->timestamps();

            $table->unique(['attempt_id', 'bundle_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_audio_plays');
    }
};

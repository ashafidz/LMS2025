<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_parts', function (Blueprint $table) {
            $table->string('audio_path')->nullable()->after('time_limit_minutes');
            $table->unsignedInteger('audio_duration_sec')->nullable()->after('audio_path');
        });

        Schema::create('assessment_part_audio_plays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained('assessment_attempts')->cascadeOnDelete();
            $table->foreignId('part_id')->constrained('assessment_parts')->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamps();

            $table->unique(['attempt_id', 'part_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_part_audio_plays');

        Schema::table('assessment_parts', function (Blueprint $table) {
            $table->dropColumn(['audio_path', 'audio_duration_sec']);
        });
    }
};

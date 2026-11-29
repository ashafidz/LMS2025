<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bundle_id')->constrained('assessment_bundles')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            // fill, choice, multi_pick, match, letters, order, writing
            $table->string('mechanism', 16);
            $table->text('prompt')->nullable();
            $table->json('options')->nullable();
            $table->json('answer');
            $table->decimal('points', 5, 2)->default(1);
            $table->text('explanation')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_items');
    }
};

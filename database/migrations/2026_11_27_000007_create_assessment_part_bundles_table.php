<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_part_bundles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('part_id')->constrained('assessment_parts')->cascadeOnDelete();
            $table->foreignId('bundle_id')->constrained('assessment_bundles');
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['part_id', 'bundle_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_part_bundles');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_bundles', function (Blueprint $table) {
            $table->json('layout')->nullable()->after('pool');
        });
    }

    public function down(): void
    {
        Schema::table('assessment_bundles', function (Blueprint $table) {
            $table->dropColumn('layout');
        });
    }
};

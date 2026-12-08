<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_topics', function (Blueprint $table) {
            // quiz = Bank Soal Kuis, assessment = Bank Soal Assessment. Topik lama otomatis quiz.
            $table->string('bank', 16)->default('quiz')->index();
        });
    }

    public function down(): void
    {
        Schema::table('question_topics', function (Blueprint $table) {
            $table->dropIndex(['bank']);
            $table->dropColumn('bank');
        });
    }
};

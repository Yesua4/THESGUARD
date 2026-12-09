<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Instructors manage the evaluation criteria (panel recommendation,
// pre-deployment defense). A school may keep one set for every defense
// (defense_type NULL) and/or one per defense type; with none, the built-in
// sheet (EvaluationCriteriaSet::DEFAULT) applies. Each evaluation keeps a copy
// of the criteria it was scored with, so editing them never changes old sheets.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluation_criteria_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('defense_type', 30)->nullable();
            $table->json('individual');
            $table->json('group');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'defense_type']);
        });

        Schema::table('evaluations', function (Blueprint $table) {
            $table->json('criteria')->nullable();
            $table->json('group_scores')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropColumn(['criteria', 'group_scores']);
        });
        Schema::dropIfExists('evaluation_criteria_sets');
    }
};

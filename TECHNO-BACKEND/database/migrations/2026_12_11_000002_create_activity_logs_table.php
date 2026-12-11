<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Audit trail. Rows are append-only: the app has no route that edits or
// deletes them, the model refuses updates and deletes, and each row carries
// an HMAC signature so a change made straight in the database shows up.
// The person's name and role are copied in, so the trail still reads right
// after an account is renamed or deleted (no foreign key on user_id).
return new class extends Migration {
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id')->nullable()->index();
            $table->unsignedBigInteger('institute_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_name')->nullable();
            $table->string('user_role', 30)->nullable();
            $table->string('action', 40)->index();
            $table->string('module', 60)->index();
            $table->text('description');
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('status', 20)->default('success');
            $table->text('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('signature', 64);
            $table->timestamp('created_at')->nullable()->index();
        });

        // Which logged activity a notification came from.
        Schema::table('notifications', function (Blueprint $table) {
            $table->unsignedBigInteger('activity_log_id')->nullable()->index();
        });

        // Scheduled reminders: remember what was already sent so the hourly
        // job never sends the same reminder twice.
        Schema::table('defense_schedules', function (Blueprint $table) {
            $table->timestamp('reminder_sent_at')->nullable();
        });
        Schema::table('tasks', function (Blueprint $table) {
            $table->timestamp('due_reminder_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('due_reminder_sent_at'));
        Schema::table('defense_schedules', fn (Blueprint $table) => $table->dropColumn('reminder_sent_at'));
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex(['activity_log_id']);
            $table->dropColumn('activity_log_id');
        });
        Schema::dropIfExists('activity_logs');
    }
};

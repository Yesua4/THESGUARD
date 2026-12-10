<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Panel recommendation (pre-deployment defense): the adviser checks the
// group's action taken on each panel comment before it goes to the panel
// member for the final verification. Status flow:
//   pending -> addressed (group) -> adviser_verified (adviser) -> verified (panel member)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('minute_items', function (Blueprint $table) {
            $table->foreignId('adviser_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('adviser_checked_at')->nullable();
            $table->text('return_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('minute_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('adviser_checked_by');
            $table->dropColumn(['adviser_checked_at', 'return_note']);
        });
    }
};

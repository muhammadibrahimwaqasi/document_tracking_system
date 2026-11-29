<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The single "ac_mukh" office type is split into two shared types: "ac" and "mukh".
        // Existing ac_mukh offices become ACs; change any Mukhtiarkar to type "mukh" from the Admin screen.
        DB::table('offices')->where('type', 'ac_mukh')->update(['type' => 'ac']);

        Schema::table('reports', function (Blueprint $t) {
            // Set when the report is requested from an office inside the system.
            $t->foreignId('requested_from_office_id')->nullable()->constrained('offices')->nullOnDelete();
            // The office's own submission (accepted later by the requester).
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('submitted_note')->nullable();
            $t->string('submitted_file_path')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $t) {
            $t->dropConstrainedForeignId('requested_from_office_id');
            $t->dropConstrainedForeignId('submitted_by');
            $t->dropConstrainedForeignId('cancelled_by');
            $t->dropColumn(['submitted_at', 'submitted_note', 'submitted_file_path', 'cancelled_at']);
        });
    }
};

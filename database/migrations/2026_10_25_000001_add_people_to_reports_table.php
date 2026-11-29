<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $t) {
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('received_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $t) {
            $t->dropConstrainedForeignId('requested_by');
            $t->dropConstrainedForeignId('received_by');
            $t->dropColumn('received_note');
        });
    }
};

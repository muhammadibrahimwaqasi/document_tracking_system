<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $t) {
            // The scan with a QR code added by the system. The original (scan_path) is never changed.
            $t->string('stamped_path')->nullable();
            // none, pending, ready, failed, unsupported
            $t->string('stamp_status')->default('none');
            $t->string('stamp_position')->default('top-band');
            $t->string('stamp_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $t) {
            $t->dropColumn(['stamped_path', 'stamp_status', 'stamp_position', 'stamp_error']);
        });
    }
};

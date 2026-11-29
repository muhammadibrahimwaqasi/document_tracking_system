<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->string('barcode_id')->unique();
            $t->string('direction')->default('inward'); // inward, outward
            $t->string('subject');
            $t->string('source');
            $t->text('description')->nullable();
            $t->date('received_on');
            $t->foreignId('case_file_id')->nullable()->constrained('case_files')->nullOnDelete();
            $t->string('scan_path')->nullable();
            // registered, filed, with_dc, with_officer, with_branch, closed
            $t->string('status')->default('registered');
            // "Awaiting report" can happen at any level, so it is a separate flag
            $t->boolean('awaiting_report')->default(false);
            $t->foreignId('current_office_id')->nullable()->constrained('offices')->nullOnDelete();
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps();
            $t->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};

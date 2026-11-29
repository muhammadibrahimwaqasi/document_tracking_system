<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('document_id')->constrained()->cascadeOnDelete();
            $t->foreignId('from_office_id')->nullable()->constrained('offices')->nullOnDelete();
            $t->foreignId('to_office_id')->nullable()->constrained('offices')->nullOnDelete();
            // register, forward, return, report_request, report_received, close
            $t->string('action');
            $t->text('remark')->nullable();
            $t->foreignId('acted_by')->constrained('users');
            $t->timestamp('sent_at')->useCurrent();
            $t->timestamp('received_at')->nullable();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['document_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movements');
    }
};

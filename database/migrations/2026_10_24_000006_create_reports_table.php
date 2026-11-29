<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('document_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requested_by_office_id')->constrained('offices');
            $t->string('requested_from'); // who the report was requested from (free text)
            $t->text('purpose')->nullable();
            $t->timestamp('requested_at')->useCurrent();
            $t->timestamp('received_at')->nullable();
            $t->string('file_path')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offices', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('type'); // dc, ri, adc, acr, hq, branch, ac, mukh
            $t->foreignId('parent_id')->nullable()->constrained('offices')->nullOnDelete();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offices');
    }
};

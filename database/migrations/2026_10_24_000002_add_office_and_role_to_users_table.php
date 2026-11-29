<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('office_id')->nullable()->after('id')->constrained('offices')->nullOnDelete();
            $t->string('role')->default('branch'); // admin, ri_operator, officer, branch, ac_mukh
            $t->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('office_id');
            $t->dropColumn(['role', 'is_active']);
        });
    }
};

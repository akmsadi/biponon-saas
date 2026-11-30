<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Organizations that sign themselves up pay one month at a time. Those a super-admin creates keep
     * requires_payment false and never need to pay.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->boolean('requires_payment')->default(false)->after('status');
            $table->timestamp('paid_until')->nullable()->after('requires_payment');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['requires_payment', 'paid_until']);
        });
    }
};

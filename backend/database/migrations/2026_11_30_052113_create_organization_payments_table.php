<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per paid Stripe Checkout session, each buying one month. The session id is unique so a payment
     * reported twice (success page and webhook) is only counted once.
     */
    public function up(): void
    {
        Schema::create('organization_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stripe_checkout_session_id')->unique();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->unsignedInteger('amount');
            $table->string('currency', 3);
            $table->timestamp('period_starts_at');
            $table->timestamp('period_ends_at');
            $table->timestamp('paid_at');
            $table->string('receipt_url', 2048)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_payments');
    }
};

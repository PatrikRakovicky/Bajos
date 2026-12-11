<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->string('status')->index();

            $table->string('product_name');
            $table->unsignedBigInteger('price_cents');
            $table->unsignedBigInteger('fee_cents');
            $table->unsignedBigInteger('seller_amount_cents');
            $table->unsignedBigInteger('total_cents');
            $table->char('currency', 3);

            $table->string('stripe_checkout_session_id')->nullable()->unique();
            $table->text('checkout_url')->nullable();
            $table->timestamp('checkout_expires_at')->nullable();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->string('stripe_charge_id')->nullable()->index();
            $table->string('stripe_transfer_id')->nullable();
            $table->string('stripe_refund_id')->nullable();

            $table->string('tracking_code')->nullable();
            $table->text('dispute_reason')->nullable();
            $table->text('resolution_note')->nullable();
            $table->text('payout_error')->nullable();

            $table->timestamp('paid_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('auto_release_at')->nullable()->index();
            $table->timestamp('disputed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};

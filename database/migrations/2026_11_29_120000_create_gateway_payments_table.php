<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per QR/checkout session opened on a payment gateway (YouPI-PG).
        // Updated by its webhooks and by status polling; linked to the sale
        // once staff complete it.
        Schema::create('gateway_payments', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 16)->default('youpi');
            $table->string('payment_id', 64)->unique();          // gateway session id
            $table->string('order_id', 64)->unique();            // our reference sent to the gateway
            $table->decimal('amount', 10, 2);
            $table->string('status', 16)->default('pending');     // GatewayPaymentStatus
            $table->string('settlement_state', 24)->nullable();   // NOT_RECONCILED / RECONCILED
            $table->string('utr', 32)->nullable();
            $table->unsignedTinyInteger('verification_level')->default(0);
            $table->string('last_event', 32)->nullable();
            $table->string('checkout_url', 500)->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('draw_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sale_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->json('raw')->nullable();                      // last gateway payload
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        // Webhook deliveries already processed (the gateway retries with the same id).
        Schema::create('gateway_webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 16);
            $table->string('delivery_id', 64);
            $table->string('event', 32)->nullable();
            $table->string('payment_id', 64)->nullable()->index();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['provider', 'delivery_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_webhook_deliveries');
        Schema::dropIfExists('gateway_payments');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->char('phone', 10)->unique();   // Indian mobile, no +91
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Gap-free invoice numbers per year: LD-2026-000123.
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 24)->unique();
            $table->foreignId('draw_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->decimal('total_amount', 10, 2);
            $table->string('payment_method', 16);             // PaymentMethodType
            $table->string('payment_status', 16);             // PaymentStatus
            $table->foreignId('sold_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 16)->default('completed'); // SaleStatus
            $table->dateTime('paid_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['sold_by', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index(['draw_id', 'status']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->foreignId('set_type_id')->nullable()->constrained()->nullOnDelete();
            // Snapshot of what was printed on the receipt.
            $table->string('series', 4);
            $table->char('number', 6);
            $table->char('line_group', 36)->nullable();     // tickets sold together as one set
            $table->decimal('price', 10, 2);
            $table->timestamps();

            $table->index('ticket_id');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->string('method', 16);                     // PaymentMethodType
            $table->string('reference', 64)->nullable();      // UTR / gateway payment id
            $table->decimal('amount', 10, 2);
            $table->string('status', 16);                     // PaymentStatus
            $table->json('raw_payload')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['method', 'reference']);
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreign('sale_id')->references('id')->on('sales')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropForeign(['sale_id']);
        });
        Schema::dropIfExists('payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('invoice_sequences');
        Schema::dropIfExists('customers');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per stock entry action (range / set / import) so a
        // mistaken entry can be traced and undone.
        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draw_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 16);                  // StockEntryMethod
            $table->unsignedInteger('ticket_count')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        // One row per physical paper ticket.
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draw_id')->constrained()->restrictOnDelete();
            $table->string('series', 4);
            $table->char('number', 6);
            $table->string('status', 16)->default('available'); // TicketStatus
            $table->foreignId('held_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('hold_expires_at')->nullable();
            $table->unsignedBigInteger('sale_id')->nullable()->index(); // FK added with the sales table (Phase 4)
            $table->foreignId('stock_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 191)->nullable();
            $table->timestamps();

            $table->unique(['draw_id', 'series', 'number']);
            $table->index(['draw_id', 'status']);
            $table->index(['draw_id', 'number']);
            $table->index(['status', 'hold_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('stock_batches');
    }
};

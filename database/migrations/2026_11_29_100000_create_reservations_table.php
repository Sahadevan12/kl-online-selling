<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('draw_id')->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('active');      // ReservationStatus
            $table->dateTime('expires_at');
            $table->foreignId('converted_sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('notes', 255)->nullable();
            $table->decimal('total_amount', 10, 2)->default(0);   // at reservation time
            $table->unsignedInteger('ticket_count')->default(0);
            $table->timestamps();

            $table->index(['status', 'expires_at']);
        });

        // Tickets held for a phone reservation point at it. They keep
        // status = held and hold_expires_at = the reservation's expiry.
        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('reservation_id')->nullable()->after('hold_set_type_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reservation_id');
        });
        Schema::dropIfExists('reservations');
    }
};

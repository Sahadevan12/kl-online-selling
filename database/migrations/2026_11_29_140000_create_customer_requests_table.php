<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A customer asked for tickets from the shared stock link. Nothing is
        // held or sold by this row: staff turn it into a reservation, and the
        // customer pays at the counter.
        Schema::create('customer_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draw_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->char('phone', 10);
            $table->json('items');                                  // [{set_type_id, set_type, number, series[], tickets}]
            $table->unsignedSmallInteger('ticket_count');
            $table->decimal('total_amount', 10, 2);
            $table->string('status', 16)->default('new');           // CustomerRequestStatus
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('handled_at')->nullable();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('staff_note', 255)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_requests');
    }
};

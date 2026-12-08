<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A customer's booking from the shared link now holds its tickets at once,
 * so two customers can't book the same ticket. This column says which
 * booking holds the ticket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('customer_request_id')->nullable()->after('reservation_id')
                ->constrained('customer_requests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_request_id');
        });
    }
};

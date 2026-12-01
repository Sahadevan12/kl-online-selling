<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A photo of real paper tickets, taken once at stock entry and shown on
        // the customer link. One photo can cover many tickets (a full set laid
        // out), so tickets point at it.
        Schema::create('ticket_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draw_id')->constrained()->cascadeOnDelete();
            $table->char('number', 6)->nullable();       // the number shown in the photo
            $table->string('path', 191);                 // relative to public/
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['draw_id', 'number']);
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('photo_id')->nullable()->after('stock_batch_id')->constrained('ticket_photos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('photo_id');
        });
        Schema::dropIfExists('ticket_photos');
    }
};

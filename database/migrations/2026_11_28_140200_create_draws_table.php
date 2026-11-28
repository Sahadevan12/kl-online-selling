<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('draws', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lottery_id')->constrained()->restrictOnDelete();
            $table->string('draw_number', 20)->unique();   // "W-812"
            $table->date('draw_date');
            $table->dateTime('sale_close_at');
            // Printed face value for this draw, copied from the lottery when the
            // draw is created. This is the only price a ticket can be sold at.
            $table->decimal('face_price', 10, 2);
            $table->string('status', 16)->default('draft'); // DrawStatus
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'sale_close_at']);
            $table->index('draw_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('draws');
    }
};

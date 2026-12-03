<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lotteries', function (Blueprint $table) {
            $table->unsignedTinyInteger('draw_day')->nullable()->after('category');   // weekly: 0 = Sunday … 6 = Saturday
            $table->unsignedTinyInteger('draw_month')->nullable()->after('draw_day'); // bumper: 1 = January … 12
        });
    }

    public function down(): void
    {
        Schema::table('lotteries', function (Blueprint $table) {
            $table->dropColumn(['draw_day', 'draw_month']);
        });
    }
};

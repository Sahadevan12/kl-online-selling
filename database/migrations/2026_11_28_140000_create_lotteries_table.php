<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lotteries', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('code', 4)->unique();
            $table->string('category', 16)->index();      // LotteryCategory
            $table->decimal('face_price', 10, 2);          // default for new draws
            $table->json('series');                        // ["WA","WB",...]
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lotteries');
    }
};

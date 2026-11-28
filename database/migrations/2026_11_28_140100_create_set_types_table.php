<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('set_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->string('applies_to', 16);                       // SetTypeScope
            $table->unsignedTinyInteger('series_count')->nullable(); // null = every series of the draw
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Which series make up a partial set (e.g. half set) for a lottery.
        // When no row exists, the first `series_count` series are used.
        Schema::create('lottery_set_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lottery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('set_type_id')->constrained()->cascadeOnDelete();
            $table->json('series');
            $table->timestamps();
            $table->unique(['lottery_id', 'set_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lottery_set_series');
        Schema::dropIfExists('set_types');
    }
};

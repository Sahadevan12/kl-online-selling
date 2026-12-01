<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Secret the customer's phone keeps so "My Bookings" can show the
        // request's status without a login (ids alone are guessable).
        Schema::table('customer_requests', function (Blueprint $table) {
            $table->string('lookup_key', 32)->nullable()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('customer_requests', function (Blueprint $table) {
            $table->dropColumn('lookup_key');
        });
    }
};

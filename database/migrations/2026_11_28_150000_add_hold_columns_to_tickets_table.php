<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Holds made on the sell screen. Tickets held together (a half or full set)
 * share a hold_group, and hold_set_type_id says how they were picked, so the
 * sale can record the set type per item.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->char('hold_group', 36)->nullable()->after('hold_expires_at')->index();
            $table->foreignId('hold_set_type_id')->nullable()->after('hold_group')->constrained('set_types')->nullOnDelete();
            $table->index(['held_by', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['held_by', 'status']);
            $table->dropConstrainedForeignId('hold_set_type_id');
            $table->dropIndex(['hold_group']);
            $table->dropColumn('hold_group');
        });
    }
};

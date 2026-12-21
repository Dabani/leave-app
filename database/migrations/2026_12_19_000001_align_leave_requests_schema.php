<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The migrations in this repository created leave_requests.leave_type as an
 * enum of only 3 values and `reason` as NOT NULL, while the live database was
 * altered by hand (8 leave types, form allows an empty reason). A fresh install
 * therefore threw "Data truncated for column leave_type" / "Column reason
 * cannot be null" (HTTP 500) as soon as someone applied for Annual Leave or left
 * the reason empty.
 *
 * This migration aligns the schema and is safe to run on the live database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->string('leave_type', 50)->change();
            $table->string('status', 20)->default('Pending')->change();
            $table->text('reason')->nullable()->change();
        });

        // Normalise historic lower-case values written by older code
        foreach (['Pending', 'Approved', 'Rejected'] as $status) {
            DB::table('leave_requests')
                ->whereRaw('LOWER(status) = ?', [strtolower($status)])
                ->where('status', '!=', $status)
                ->update(['status' => $status]);
        }
    }

    public function down(): void
    {
        // Intentionally not reverting to the broken enum definitions.
    }
};

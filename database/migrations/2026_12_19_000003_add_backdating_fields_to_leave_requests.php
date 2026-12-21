<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->boolean('is_backdated')->default(false);
            $table->unsignedBigInteger('recorded_by')->nullable();   // HR/admin who entered it on behalf of the employee
            $table->text('backdate_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropColumn(['is_backdated', 'recorded_by', 'backdate_reason']);
        });
    }
};

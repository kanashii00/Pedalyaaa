<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rentals', function (Blueprint $table) {
            $table->index(['status', 'expectedEndTime'], 'rentals_status_expected_end_idx');
            $table->index(['status', 'returnDeadline'], 'rentals_status_return_deadline_idx');
        });
    }

    public function down(): void
    {
        Schema::table('rentals', function (Blueprint $table) {
            $table->dropIndex('rentals_status_expected_end_idx');
            $table->dropIndex('rentals_status_return_deadline_idx');
        });
    }
};

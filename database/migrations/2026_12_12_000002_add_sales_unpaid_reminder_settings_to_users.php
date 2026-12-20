<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('sales_unpaid_reminder_enabled')->default(true);
            $table->time('sales_unpaid_reminder_time')->default('09:00:00');
            $table->timestamp('sales_unpaid_reminder_last_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'sales_unpaid_reminder_enabled',
                'sales_unpaid_reminder_time',
                'sales_unpaid_reminder_last_sent_at',
            ]);
        });
    }
};

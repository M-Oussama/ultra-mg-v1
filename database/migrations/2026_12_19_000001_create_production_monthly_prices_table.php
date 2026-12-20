<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('production_monthly_prices', function (Blueprint $table) {
            $table->id();
            // Legacy departments and users tables use MyISAM and cannot enforce foreign keys.
            $table->unsignedBigInteger('department_id');
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('price_per_kg', 20, 3);
            $table->unsignedBigInteger('updated_by')->nullable()->index();
            $table->timestamps();
            $table->unique(['department_id', 'year', 'month'], 'production_monthly_price_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_monthly_prices');
    }
};

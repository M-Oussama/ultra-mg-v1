<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shift_planning_lock', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
        });
        DB::table('shift_planning_lock')->insert(['id' => 1]);
        Schema::create('shift_machines', function (Blueprint $table) {
            $table->id();
            $table->timestamp('created_at');
        });
        Schema::create('shift_rotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained('shift_machines');
            $table->string('name', 120);
            $table->date('effective_date');
            $table->date('cycle_start');
            $table->boolean('enabled');
            $table->boolean('continuous');
            $table->unique(['machine_id', 'effective_date']);
        });
        Schema::create('shift_rotation_assignments', function (Blueprint $table) {
            $table->foreignId('rotation_id')->constrained('shift_rotations');
            // Legacy employees tables use MyISAM. Validate employee IDs in the application.
            $table->unsignedBigInteger('employee_id')->index();
            $table->unsignedTinyInteger('position');
            $table->primary(['rotation_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_rotation_assignments');
        Schema::dropIfExists('shift_rotations');
        Schema::dropIfExists('shift_machines');
        Schema::dropIfExists('shift_planning_lock');
    }
};

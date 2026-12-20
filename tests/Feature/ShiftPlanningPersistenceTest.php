<?php

namespace Tests\Feature;

use App\Http\Controllers\ShiftPlanningController;
use Illuminate\Support\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ShiftPlanningPersistenceTest extends TestCase
{
    public function testCoverageAndIndependentPlansWithTheSameEmployees(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('surname');
            $table->boolean('active');
        });
        Schema::create('attendance_active_employees', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id');
            $table->integer('month');
            $table->integer('year');
            $table->boolean('is_active');
        });
        Schema::create('attendance_active_employee_months', function (Blueprint $table) {
            $table->integer('month');
            $table->integer('year');
        });
        $migration = require database_path('migrations/2026_12_14_000001_create_shift_planning_tables.php');
        $migration->up();
        $settingsMigration = require database_path('migrations/2026_12_14_000002_add_shift_rotation_settings.php');
        $settingsMigration->up();
        for ($id = 1; $id <= 4; $id++) {
            DB::table('employees')->insert(['id' => $id, 'name' => "Employee $id", 'surname' => 'Test', 'active' => $id !== 4]);
        }
        $today = now('Africa/Algiers');
        DB::table('attendance_active_employees')->insert([
            'employee_id' => 4, 'month' => $today->month, 'year' => $today->year, 'is_active' => true,
        ]);
        Carbon::setTestNow($today);

        $controller = new ShiftPlanningController();
        $payload = [
            'name' => 'Machine 1',
            'effective_date' => '2027-01-01',
            'cycle_start' => '2027-01-01',
            'enabled' => true,
            'continuous' => true,
            'assignments' => [],
        ];
        $save = static fn ($body) => $controller->store(Request::create('/api/attendance-plans/shifts', 'POST', $body));
        try {
            $save($payload);
            $this->fail('A continuous machine with no employees was accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('assignments', $error->errors());
        }

        for ($position = 0; $position < 4; $position++) {
            $payload['assignments'][] = ['employee_id' => $position + 1, 'position' => $position];
        }
        $this->assertSame(201, $save($payload)->getStatusCode());
        $response = $controller->index()->getData(true);
        $this->assertCount(4, $response['employees']);
        $this->assertTrue(collect($response['employees'])->firstWhere('id', 4)['active']);
        $this->assertCount(4, $response['rotations'][0]['assignments']);

        $payload['name'] = 'Machine 2';
        $this->assertSame(201, $save($payload)->getStatusCode());
        $this->assertSame(2, DB::table('shift_machines')->count());
        $this->assertSame(2, DB::table('shift_rotations')->count());
        try {
            $payload['machine_id'] = $response['rotations'][0]['machine_id'];
            $payload['effective_date'] = max('2027-01-08', $today->copy()->addDay()->toDateString());
            $payload['name'] = 'Machine 1 revised';
            $this->assertSame(201, $save($payload)->getStatusCode());
            $versions = collect($controller->index()->getData(true)['rotations'])
                ->where('machine_id', $payload['machine_id'])->values()->all();
            $this->assertSame(['Machine 1', 'Machine 1 revised'], array_column($versions, 'name'));
            $payload['revision_id'] = $versions[0]['id'];
            $payload['effective_date'] = $versions[0]['effective_date'];
            $payload['name'] = 'Équipe A';
            $payload['continuous'] = false;
            $payload['assignments'] = [['employee_id' => 4, 'position' => 2]];
            $payload['settings'] = [
                'work_days' => 6, 'rest_days' => 2,
                'hours' => [
                    ['start' => '07:00', 'end' => '15:00'],
                    ['start' => '15:00', 'end' => '23:00'],
                    ['start' => '23:00', 'end' => '07:00'],
                ],
            ];
            $this->assertSame(200, $save($payload)->getStatusCode());
            $updated = collect($controller->index()->getData(true)['rotations'])
                ->where('machine_id', $payload['machine_id'])->values()->all();
            $this->assertSame(['Équipe A', 'Machine 1 revised'], array_column($updated, 'name'));
            $this->assertSame($payload['assignments'], $updated[0]['assignments']);
            $this->assertSame($payload['settings'], $updated[0]['settings']);
            $this->assertSame(12, $updated[1]['settings']['work_days']);
            $plan = $payload['machine_id'];
            $this->assertSame(200, $controller->destroyVersion($plan, $updated[1]['id'])->getStatusCode());
            $this->assertFalse(DB::table('shift_rotation_assignments')->where('rotation_id', $updated[1]['id'])->exists());
            $this->assertTrue(DB::table('shift_rotations')->where('id', $updated[0]['id'])->exists());
            $this->assertSame(200, $controller->destroy($plan)->getStatusCode());
            $this->assertFalse(DB::table('shift_rotation_assignments')->where('rotation_id', $updated[0]['id'])->exists());
            $this->assertSame(1, DB::table('shift_machines')->count());
            $this->assertSame(4, DB::table('employees')->count());
        } finally {
            Carbon::setTestNow();
        }
    }
}

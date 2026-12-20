<?php

namespace Tests\Unit;

use App\Services\ShiftRotation;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class ShiftRotationTest extends TestCase
{
    public function testCustomCycleAndOvernightRevisionBoundary(): void
    {
        $settings = [
            'work_days' => 6,
            'rest_days' => 2,
            'hours' => [
                ['start' => '05:00', 'end' => '13:00'],
                ['start' => '13:00', 'end' => '21:00'],
                ['start' => '21:00', 'end' => '07:00'],
            ],
        ];
        $this->assertSame(3, ShiftRotation::phase('2026-12-28', '2027-01-03', 0, $settings));
        $this->assertSame(0, ShiftRotation::phase('2026-12-28', '2027-01-05', 0, $settings));

        $night = $this->revision(1, '2026-12-28', '2026-12-28', 2);
        $night['settings'] = $settings;
        $morning = $this->revision(1, '2026-12-29', '2026-12-29', 0);
        $morning['settings'] = $settings;
        $this->assertSame([42, '2026-12-29'], ShiftRotation::conflicts([$night, $morning]));
        $this->assertFalse(ShiftRotation::coversDayAndNight($night));
    }

    public function testCycleContinuesAcrossYears(): void
    {
        $anchor = CarbonImmutable::parse('2026-12-28', 'UTC');
        $phases = [];
        for ($day = 0; $day < 16; $day++) {
            $phases[] = ShiftRotation::phase($anchor->toDateString(), $anchor->addDays($day)->toDateString(), 0);
        }
        $this->assertSame([0, 0, 0, 0, 1, 1, 1, 1, 2, 2, 2, 2, 3, 3, 3, 3], $phases);
        $this->assertSame(0, ShiftRotation::phase('2026-12-28', '2027-01-13', 0));
    }

    public function testCollisionInDifferentCalendarsIsFoundAfterTheFirstBlock(): void
    {
        $first = $this->revision(1, '2026-12-28', '2026-12-28', 2);
        $second = $this->revision(2, '2026-12-28', '2026-12-27', 1);
        $this->assertSame([42, '2026-12-31'], ShiftRotation::conflicts([$first, $second]));
    }

    public function testNonOverlappingCoverageAndEffectiveTransfer(): void
    {
        $first = $this->revision(1, '2026-12-28', '2026-12-28', 0);
        $second = $this->revision(2, '2026-12-28', '2026-12-28', 1);
        $this->assertNull(ShiftRotation::conflicts([$first, $second]));
        $stop = $this->revision(1, '2027-01-03', '2026-12-28', 0);
        $stop['enabled'] = false;
        $move = $this->revision(2, '2027-01-03', '2026-12-28', 0);
        $this->assertNull(ShiftRotation::conflicts([$first, $second, $stop, $move]));
    }

    private function revision(int $machine, string $effective, string $anchor, int $position): array
    {
        return [
            'machine_id' => $machine,
            'effective_date' => $effective,
            'cycle_start' => $anchor,
            'enabled' => true,
            'assignments' => [['employee_id' => 42, 'position' => $position]],
        ];
    }
}

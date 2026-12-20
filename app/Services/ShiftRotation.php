<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class ShiftRotation
{
    public static function settings(array $rotation): array
    {
        return $rotation['settings'] ?? [
            'work_days' => 12,
            'rest_days' => 4,
            'hours' => [
                ['start' => '06:00', 'end' => '14:00'],
                ['start' => '14:00', 'end' => '22:00'],
                ['start' => '22:00', 'end' => '06:00'],
            ],
        ];
    }

    private static function blocks(array $settings): array
    {
        $work = (int) $settings['work_days'];
        return [intdiv($work + 2, 3), intdiv($work + 1, 3), intdiv($work, 3), (int) $settings['rest_days']];
    }

    public static function phase(string $start, string $date, int $position, ?array $settings = null): int
    {
        $blocks = self::blocks(self::settings(['settings' => $settings]));
        $days = CarbonImmutable::parse($start, 'UTC')->diffInDays(CarbonImmutable::parse($date, 'UTC'), false);
        $offset = (int) $days + array_sum(array_slice($blocks, 0, $position));
        $cycle = array_sum($blocks);
        $offset = (($offset % $cycle) + $cycle) % $cycle;
        foreach ($blocks as $phase => $length) {
            if ($offset < $length) {
                return $phase;
            }
            $offset -= $length;
        }
        throw new \LogicException('Invalid shift cycle.');
    }

    private static function window(array $hours): array
    {
        [$hour, $minute] = explode(':', $hours['start']);
        $start = 60 * $hour + $minute;
        [$hour, $minute] = explode(':', $hours['end']);
        $end = 60 * $hour + $minute;
        return [$start, $end < $start ? $end + 1440 : $end];
    }

    public static function coversDayAndNight(array $rotation): bool
    {
        $settings = self::settings($rotation);
        [$morning, $afternoon, $night] = array_map([self::class, 'window'], $settings['hours']);
        if ($morning[1] !== $afternoon[0] || $afternoon[1] !== $night[0] || $night[1] !== $morning[0] + 1440) {
            return false;
        }
        $anchor = CarbonImmutable::parse($rotation['cycle_start'], 'UTC');
        $positions = array_unique(array_column($rotation['assignments'], 'position'));
        for ($day = 0; $day < array_sum(self::blocks($settings)); $day++) {
            $date = $anchor->addDays($day)->toDateString();
            $covered = array_map(fn ($position) => self::phase($rotation['cycle_start'], $date, $position, $settings), $positions);
            if (array_diff([0, 1, 2], $covered)) {
                return false;
            }
        }
        return true;
    }

    public static function conflicts(array $rotations): ?array
    {
        $byEmployee = [];
        foreach ($rotations as $rotation) {
            foreach ($rotation['assignments'] as $assignment) {
                $byEmployee[$assignment['employee_id']][$rotation['machine_id']] = true;
            }
        }
        $byMachine = [];
        foreach ($rotations as $rotation) {
            $byMachine[$rotation['machine_id']][] = $rotation;
        }
        foreach ($byMachine as &$versions) {
            usort($versions, static fn ($a, $b) => strcmp($b['effective_date'], $a['effective_date']));
        }
        unset($versions);

        $dates = array_values(array_unique(array_column($rotations, 'effective_date')));
        sort($dates);
        foreach ($dates as $index => $start) {
            $next = $dates[$index + 1] ?? null;
            $first = CarbonImmutable::parse($start, 'UTC');
            $previous = $first->subDay()->toDateString();
            $current = self::at($byMachine, $start);
            $before = self::at($byMachine, $previous);
            foreach ($byEmployee as $employee => $plans) {
                $entries = self::employeeEntries($current, $plans, $employee);
                if (!$entries) {
                    continue;
                }
                $prior = self::employeeEntries($before, $plans, $employee);
                // Check the revision boundary, then each pair for its joint period.
                if (self::dayOverlaps($entries, $prior, $start, $previous)) {
                    return [$employee, $start];
                }
                foreach ($entries as $i => $left) {
                    foreach (array_slice($entries, $i) as $right) {
                        $a = $left['cycle'];
                        $b = $right['cycle'];
                        while ($b !== 0) {
                            [$a, $b] = [$b, $a % $b];
                        }
                        $period = intdiv($left['cycle'] * $right['cycle'], $a);
                        $pair = $left === $right ? [$left] : [$left, $right];
                        for ($day = 1; $day <= $period; $day++) {
                            $date = $first->addDays($day)->toDateString();
                            if ($next !== null && $date >= $next) {
                                break;
                            }
                            if (self::dayOverlaps($pair, $pair, $date, $first->addDays($day - 1)->toDateString())) {
                                return [$employee, $date];
                            }
                        }
                    }
                }
            }
        }
        return null;
    }

    private static function employeeEntries(array $active, array $plans, int $employee): array
    {
        $entries = [];
        foreach (array_intersect_key($active, $plans) as $rotation) {
            if (!isset($rotation['positions'][$employee])) {
                continue;
            }
            $settings = self::settings($rotation);
            $entries[] = [
                'machine_id' => $rotation['machine_id'],
                'anchor' => $rotation['cycle_start'],
                'position' => $rotation['positions'][$employee],
                'settings' => $settings,
                'cycle' => array_sum(self::blocks($settings)),
            ];
        }
        return $entries;
    }

    private static function dayOverlaps(array $entries, array $prior, string $date, string $previous): bool
    {
        $windows = [];
        foreach ([[$prior, $previous, -1440], [$entries, $date, 0]] as [$versions, $day, $offset]) {
            foreach ($versions as $entry) {
                $phase = self::phase($entry['anchor'], $day, $entry['position'], $entry['settings']);
                if ($phase === 3) {
                    continue;
                }
                [$start, $end] = self::window($entry['settings']['hours'][$phase]);
                $start += $offset;
                $end += $offset;
                if ($end <= 0) {
                    continue;
                }
                foreach ($windows as [$otherStart, $otherEnd]) {
                    if ($start < $otherEnd && $otherStart < $end) {
                        return true;
                    }
                }
                $windows[] = [$start, $end];
            }
        }
        return false;
    }

    private static function at(array $byMachine, string $date): array
    {
        $active = [];
        foreach ($byMachine as $id => $versions) {
            foreach ($versions as $version) {
                if ($version['effective_date'] <= $date) {
                    if ($version['enabled']) {
                        $version['positions'] = array_column($version['assignments'], 'position', 'employee_id');
                        $active[$id] = $version;
                    }
                    break;
                }
            }
        }
        return $active;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\ShiftRotation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShiftPlanningController extends Controller
{
    public function index(): JsonResponse
    {
        $today = now('Africa/Algiers');
        $roster = $this->activeAttendanceIds($today);
        return response()->json([
            'today' => $today->toDateString(),
            'employees' => Employee::query()->without(['birthCity', 'cardIssuedCity'])
                ->orderBy('name')->orderBy('surname')->get(['id', 'name', 'surname', 'active'])
                ->map(static fn (Employee $employee) => [
                    'id' => $employee->id,
                    'name' => $employee->name,
                    'surname' => $employee->surname,
                    'active' => $employee->active || isset($roster[$employee->id]),
                ]),
            'rotations' => $this->rotations(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'machine_id' => 'nullable|integer|exists:shift_machines,id',
            'revision_id' => 'nullable|integer|exists:shift_rotations,id',
            'name' => 'required|string|max:120',
            'effective_date' => 'required|date_format:Y-m-d',
            'cycle_start' => 'required|date_format:Y-m-d|before_or_equal:effective_date',
            'enabled' => 'required|boolean',
            'continuous' => 'required|boolean',
            'settings' => 'sometimes|required|array:work_days,rest_days,hours',
            'settings.work_days' => 'required_with:settings|integer|between:3,31',
            'settings.rest_days' => 'required_with:settings|integer|between:0,31',
            'settings.hours' => 'required_with:settings|array|size:3',
            'settings.hours.0' => 'required_with:settings|array:start,end',
            'settings.hours.1' => 'required_with:settings|array:start,end',
            'settings.hours.2' => 'required_with:settings|array:start,end',
            'settings.hours.*.start' => 'required|date_format:H:i',
            'settings.hours.*.end' => 'required|date_format:H:i',
            'assignments' => 'present|array',
            'assignments.*.employee_id' => 'required|integer|distinct|exists:employees,id',
            'assignments.*.position' => 'required|integer|between:0,3',
        ]);

        return DB::transaction(function () use ($data) {
            DB::table('shift_planning_lock')->where('id', 1)->lockForUpdate()->first();
            $machine = isset($data['machine_id']) ? (int) $data['machine_id'] : null;
            abort_if($machine !== null && !DB::table('shift_machines')->where('id', $machine)->exists(), 404);
            $versions = $this->rotations();
            $revisionId = isset($data['revision_id']) ? (int) $data['revision_id'] : null;
            unset($data['revision_id']);
            $previous = $revisionId === null ? null : collect($versions)->firstWhere('id', $revisionId);
            if ($revisionId !== null && (!$previous || $previous['machine_id'] !== $machine)) {
                throw ValidationException::withMessages(['revision_id' => 'Cette version ne correspond pas au planning.']);
            }
            $data['settings'] = ShiftRotation::settings($data + ['settings' => $previous['settings'] ?? null]);
            foreach ($data['settings']['hours'] as $hours) {
                if ($hours['start'] === $hours['end']) {
                    throw ValidationException::withMessages(['settings.hours' => 'Chaque poste doit avoir une heure de début et de fin différente.']);
                }
            }
            $otherVersions = array_values(array_filter($versions, static fn ($version) => $version['id'] !== $revisionId));
            foreach ($otherVersions as $version) {
                if ($version['machine_id'] === $machine && $version['effective_date'] === $data['effective_date']) {
                    throw ValidationException::withMessages([
                        'effective_date' => 'Une version existe déjà à cette date. Ouvrez cette version pour la modifier.',
                    ]);
                }
            }
            $data['assignments'] = array_map(static fn ($assignment) => [
                'employee_id' => (int) $assignment['employee_id'],
                'position' => (int) $assignment['position'],
            ], $data['assignments']);
            if ($data['enabled']) {
                $roster = $this->activeAttendanceIds(now('Africa/Algiers'));
                $active = Employee::query()->without(['birthCity', 'cardIssuedCity'])
                    ->whereIn('id', array_column($data['assignments'], 'employee_id'))
                    ->get(['id', 'active'])
                    ->filter(static fn (Employee $employee) => $employee->active || isset($roster[$employee->id])
                        || in_array($employee->id, array_column($previous['assignments'] ?? [], 'employee_id'), true))
                    ->count();
                if ($active !== count($data['assignments'])) {
                    throw ValidationException::withMessages(['assignments' => 'Select active employees only.']);
                }
                if ($data['continuous'] && !ShiftRotation::coversDayAndNight($data)) {
                    throw ValidationException::withMessages([
                        'assignments' => 'La couverture 24 h/24 exige des horaires consécutifs et les trois postes couverts chaque jour du cycle.',
                    ]);
                }
            }
            $machine ??= DB::table('shift_machines')->insertGetId(['created_at' => now()]);
            $data['machine_id'] = $machine;
            $planVersions = array_values(array_filter(
                $otherVersions,
                static fn ($version) => $version['machine_id'] === $machine
            ));
            $conflict = ShiftRotation::conflicts([...$planVersions, $data]);
            if ($conflict !== null) {
                [$employee, $date] = $conflict;
                $person = Employee::query()->without(['birthCity', 'cardIssuedCity'])
                    ->find($employee, ['id', 'name', 'surname']);
                $name = $person ? trim($person->name . ' ' . $person->surname) : "#$employee";
                throw ValidationException::withMessages([
                    'assignments' => "$name has overlapping shifts on $date.",
                ]);
            }
            $assignments = $data['assignments'];
            unset($data['assignments']);
            $data['settings'] = json_encode($data['settings'], JSON_THROW_ON_ERROR);
            if ($revisionId !== null) {
                DB::table('shift_rotations')->where('id', $revisionId)->update($data);
                DB::table('shift_rotation_assignments')->where('rotation_id', $revisionId)->delete();
            }
            $rotation = $revisionId ?? DB::table('shift_rotations')->insertGetId($data);
            if ($assignments) {
                DB::table('shift_rotation_assignments')->insert(array_map(
                    static fn ($assignment) => ['rotation_id' => $rotation] + $assignment, $assignments
                ));
            }
            return response()->json(['machine_id' => $machine], $revisionId === null ? 201 : 200);
        });
    }

    public function destroy(int $plan): JsonResponse
    {
        return DB::transaction(function () use ($plan) {
            DB::table('shift_planning_lock')->where('id', 1)->lockForUpdate()->first();
            abort_unless(DB::table('shift_machines')->where('id', $plan)->exists(), 404);
            $versions = DB::table('shift_rotations')->where('machine_id', $plan);
            DB::table('shift_rotation_assignments')->whereIn('rotation_id', (clone $versions)->select('id'))->delete();
            $versions->delete();
            DB::table('shift_machines')->where('id', $plan)->delete();
            return response()->json(['deleted' => true]);
        });
    }

    public function destroyVersion(int $plan, int $version): JsonResponse
    {
        return DB::transaction(function () use ($plan, $version) {
            DB::table('shift_planning_lock')->where('id', 1)->lockForUpdate()->first();
            $versions = collect($this->rotations())->where('machine_id', $plan);
            abort_unless($versions->contains('id', $version), 404);
            $remaining = $versions->where('id', '!=', $version)->values()->all();
            if (!$remaining) {
                throw ValidationException::withMessages(['version' => 'Cette version est la dernière. Supprimez le planning entier.']);
            }
            if (($conflict = ShiftRotation::conflicts($remaining)) !== null) {
                throw ValidationException::withMessages([
                    'version' => 'La suppression provoquerait un chevauchement le ' . $conflict[1] . '.',
                ]);
            }
            DB::table('shift_rotation_assignments')->where('rotation_id', $version)->delete();
            DB::table('shift_rotations')->where('id', $version)->delete();
            return response()->json(['deleted' => true]);
        });
    }

    private function activeAttendanceIds(\Carbon\CarbonInterface $date): array
    {
        [$ids] = app(AttendancePlanningController::class)
            ->resolveActiveEmployeeIds($date->month, $date->year);
        return array_fill_keys($ids, true);
    }

    private function rotations(): array
    {
        $versions = DB::table('shift_rotations')->orderBy('effective_date')->orderBy('id')->get();
        $assignments = DB::table('shift_rotation_assignments')
            ->whereIn('rotation_id', $versions->pluck('id'))->get()->groupBy('rotation_id');
        return $versions
            ->map(static function ($entry) use ($assignments) {
                return [
                    'id' => (int) $entry->id,
                    'machine_id' => (int) $entry->machine_id,
                    'name' => $entry->name,
                    'effective_date' => $entry->effective_date,
                    'cycle_start' => $entry->cycle_start,
                    'enabled' => (bool) $entry->enabled,
                    'continuous' => (bool) $entry->continuous,
                    'settings' => isset($entry->settings) ? json_decode($entry->settings, true, 512, JSON_THROW_ON_ERROR) : null,
                    'assignments' => $assignments->get($entry->id, collect())->map(static fn ($assignment) => [
                        'employee_id' => (int) $assignment->employee_id,
                        'position' => (int) $assignment->position,
                    ])->values()->all(),
                ];
            })->all();
    }
}

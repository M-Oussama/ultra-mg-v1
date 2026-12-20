<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\ProductionMonthlyPrice;
use App\Services\ProductionMonthlyPriceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductionMonthlyPriceController extends Controller
{
    public function show(Request $request, Department $department, ProductionMonthlyPriceService $service): JsonResponse
    {
        $period = $request->validate([
            'year' => ['required', 'integer', 'between:2020,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
        ]);
        $user = $request->user();
        if ($user?->hasAssignedDepartments()) {
            abort_unless($user->canAccessDepartment($department->id), 403);
        }

        $canManage = $user->hasPermission('manage_production_prices', 'sales');
        abort_unless($canManage || $user->hasPermission('add', 'sales') || $user->hasPermission('list', 'sales'), 403);
        $price = $department->is_production ? ProductionMonthlyPrice::where('department_id', $department->id)
            ->where('year', $period['year'])
            ->where('month', $period['month'])
            ->first() : null;

        $periodDate = \Carbon\Carbon::create($period['year'], $period['month'], 1);
        $required = $service->needsPrice($department, $periodDate, $price);
        $previous = $periodDate->copy()->subMonth();
        return response()->json([
            'previous_price' => $required && $canManage
                ? ProductionMonthlyPrice::where('department_id', $department->id)
                    ->where('year', $previous->year)->where('month', $previous->month)
                    ->first()?->price_per_kg
                : null,
            'can_manage' => $canManage,
            'price_per_kg' => $canManage ? $price?->price_per_kg : null,
            'required' => $required,
        ]);
    }

    public function history(Request $request, Department $department): JsonResponse
    {
        $user = $request->user();
        if ($user->hasAssignedDepartments()) {
            abort_unless($user->canAccessDepartment($department->id), 403);
        }
        abort_unless($department->is_production, 422);
        return response()->json(['prices' => ProductionMonthlyPrice::where('department_id', $department->id)
            ->orderByDesc('year')->orderByDesc('month')->get(['year', 'month', 'price_per_kg'])]);
    }

    public function save(Request $request, Department $department): JsonResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2020,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'price_per_kg' => ['required', 'numeric', 'min:0.001', 'decimal:0,3'],
        ]);
        abort_unless($department->is_production, 422, 'Select a production department.');
        $user = $request->user();
        if ($user?->hasAssignedDepartments()) {
            abort_unless($user->canAccessDepartment($department->id), 403);
        }

        DB::transaction(function () use ($department, $data, $user) {
            DB::table('production_monthly_prices')->upsert(
                [[
                    'department_id' => $department->id,
                    'year' => $data['year'],
                    'month' => $data['month'],
                    'price_per_kg' => $data['price_per_kg'],
                    'updated_by' => $user->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]],
                ['department_id', 'year', 'month'],
                ['price_per_kg', 'updated_by', 'updated_at'],
            );

            $reports = \App\Models\Benefit::where('year', $data['year'])
                ->where('month', $data['month'])
                ->where(fn ($query) => $query->where('department_id', $department->id)
                    ->orWhereNull('department_id'))
                ->orderBy('id')->lockForUpdate()->pluck('id');
            foreach ($reports as $id) {
                app(BenefitController::class)->refreshBenefitColumns($id);
            }
        });

        return response()->json(['price_per_kg' => $data['price_per_kg']]);
    }
}

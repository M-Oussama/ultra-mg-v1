<?php

namespace App\Services;

use App\Models\Department;
use App\Models\ProductionMonthlyPrice;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class ProductionMonthlyPriceService
{
    public function requiredPrice(int $departmentId, string $saleDate): ?array
    {
        $department = Department::findOrFail($departmentId);
        $date = Carbon::parse($saleDate);
        if (!$department->is_production) {
            return null;
        }

        $price = ProductionMonthlyPrice::where('department_id', $departmentId)
            ->where('year', $date->year)
            ->where('month', $date->month)
            ->first();
        if ($this->needsPrice($department, $date, $price)) {
            return ['department_id' => $departmentId, 'year' => $date->year, 'month' => $date->month];
        }

        return null;
    }

    public function needsPrice(Department $department, Carbon $date, ?ProductionMonthlyPrice $price): bool
    {
        return $department->is_production && $date->gte(now()->startOfMonth())
            && ($price === null || (float) $price->price_per_kg <= 0);
    }

    public function ensureSaleAllowed(int $departmentId, string $saleDate): void
    {
        if ($this->requiredPrice($departmentId, $saleDate) !== null) {
            throw ValidationException::withMessages([
                'production_monthly_price' => 'Enter the production raw material price per kg for this month before saving a sale.',
            ]);
        }
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionMonthlyPrice extends Model
{
    protected $fillable = ['department_id', 'year', 'month', 'price_per_kg', 'updated_by'];

    protected $casts = [
        'department_id' => 'integer',
        'year' => 'integer',
        'month' => 'integer',
        'price_per_kg' => 'decimal:3',
    ];
}

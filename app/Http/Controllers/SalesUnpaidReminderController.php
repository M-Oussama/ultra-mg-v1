<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesUnpaidReminderController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'enabled' => (bool) $user->sales_unpaid_reminder_enabled,
            'time' => substr((string) ($user->sales_unpaid_reminder_time ?: '09:00'), 0, 5),
            'timezone' => config('app.timezone', 'Africa/Algiers'),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'time' => ['required', 'date_format:H:i'],
        ]);

        $request->user()->forceFill([
            'sales_unpaid_reminder_enabled' => $validated['enabled'],
            'sales_unpaid_reminder_time' => $validated['time'] . ':00',
            'sales_unpaid_reminder_last_sent_at' => null,
        ])->save();

        return $this->show($request);
    }
}

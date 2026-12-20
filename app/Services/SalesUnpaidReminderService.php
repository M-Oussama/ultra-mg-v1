<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class SalesUnpaidReminderService
{
    public function __construct(protected FirebaseCloudMessagingService $messaging)
    {
    }

    public function sendDueReminders(): int
    {
        if (!$this->messaging->isConfigured()) {
            return 0;
        }

        $now = now(config('app.timezone', 'Africa/Algiers'));
        $time = $now->format('H:i');
        $sent = 0;

        $users = User::query()
            ->where('sales_unpaid_reminder_enabled', true)
            ->whereNotNull('fcm_token')
            ->whereTime('sales_unpaid_reminder_time', $time . ':00')
            ->where(function (Builder $query) use ($now) {
                $query->whereNull('sales_unpaid_reminder_last_sent_at')
                    ->orWhereDate('sales_unpaid_reminder_last_sent_at', '<', $now->toDateString());
            })
            ->with(['role', 'departments'])
            ->get();

        foreach ($users as $user) {
            if (!$user->hasPermission('list', 'sales')) {
                continue;
            }

            $sales = $this->visibleUnpaidSales($user)->get(['total_amount', 'paid_amount']);
            $count = $sales->count();
            $outstanding = (float) $sales->sum(
                fn (Sale $sale) => max((float) $sale->total_amount - (float) ($sale->paid_amount ?? 0), 0)
            );

            if ($count > 0) {
                $body = sprintf(
                    '%s facture%s non réglée%s · reste %s DZD',
                    number_format($count),
                    $count === 1 ? '' : 's',
                    $count === 1 ? '' : 's',
                    number_format($outstanding, 2, ',', ' ')
                );

                if ($this->messaging->sendToToken(
                    (string) $user->fcm_token,
                    'Factures à encaisser',
                    $body,
                    [
                        'entity_type' => 'sales_unpaid_reminder',
                        'unpaid_count' => $count,
                        'outstanding_amount' => $outstanding,
                    ]
                )) {
                    $sent++;
                }
            }

            $user->forceFill(['sales_unpaid_reminder_last_sent_at' => $now])->save();
        }

        return $sent;
    }

    private function visibleUnpaidSales(User $user): Builder
    {
        $query = Sale::query()
            ->whereRaw('COALESCE(paid_amount, 0) < total_amount');

        if ($user->isGlobalAdmin()) {
            return $query;
        }

        if ($user->isDepartmentManager() && $user->hasAssignedDepartments()) {
            return $query->whereIn('department_id', $user->assignedDepartmentIds());
        }

        return $query->where('user_id', $user->id);
    }
}

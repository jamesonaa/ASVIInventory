<?php

namespace App\Services\Calendar;

use App\Models\ActivityLog;
use App\Models\JobOrder;
use App\Models\Project;
use App\Models\SupplierReceipt;
use App\Models\User;
use Carbon\Carbon;

/**
 * Events for the Operations Calendar (dashboard and Calendar page): supplier deliveries, project
 * timelines and the activity log (PO issued/received/cancelled, deliveries, BOM checks).
 * Projects and client deliveries are for everyone with the calendar; the rest only for accounts that work with it.
 */
class OperationsCalendar
{
    /** Kinds of entry (colours in the calendar) that need one of these areas as well. */
    private const NEEDS = [
        'delivery' => ['purchase_orders', 'warehouse', 'stock_records'],
        'po' => ['purchase_orders', 'warehouse'],
        'received' => ['purchase_orders', 'warehouse'],
        'bom' => ['bom_check'],
        'job' => ['job_orders.view', 'job_orders.create', 'warehouse', 'rfqs'],
    ];

    public static function shows(User $user, string $kind): bool
    {
        return ! isset(self::NEEDS[$kind]) || $user->canUse(self::NEEDS[$kind]);
    }

    /** @return array{currentMonth: Carbon, prevMonth: string, nextMonth: string, eventsByDay: array<string, list<array>>} */
    public function forMonth(?string $month, User $user): array
    {
        $monthParam = (string) $month;
        try {
            $currentMonth = preg_match('/^\d{4}-\d{2}$/', $monthParam)
                ? Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth()
                : now()->startOfMonth();
        } catch (\Throwable) {
            $currentMonth = now()->startOfMonth();
        }

        $monthStart = $currentMonth->copy()->startOfMonth();
        $monthEnd = $currentMonth->copy()->endOfMonth();

        $deliveries = ! self::shows($user, 'delivery') ? collect() : SupplierReceipt::query()
            ->with(['supplier:id,name', 'project:id,name'])
            ->where('is_opening_balance', false)
            ->whereBetween('received_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->orderBy('received_date')
            ->get();

        $projects = Project::query()
            ->where(function ($q) use ($monthStart, $monthEnd): void {
                $q->where(function ($sub) use ($monthStart, $monthEnd): void {
                    $sub->whereNotNull('start_date')
                        ->whereDate('start_date', '<=', $monthEnd->toDateString())
                        ->where(function ($endQ) use ($monthStart): void {
                            $endQ->whereNull('end_date')
                                ->orWhereDate('end_date', '>=', $monthStart->toDateString());
                        });
                })->orWhere(function ($sub) use ($monthStart, $monthEnd): void {
                    $sub->whereNull('start_date')
                        ->whereNotNull('end_date')
                        ->whereBetween('end_date', [$monthStart->toDateString(), $monthEnd->toDateString()]);
                });
            })
            ->orderBy('start_date')
            ->get();

        $eventsByDay = [];

        foreach ($deliveries as $receipt) {
            $dayKey = $receipt->received_date->toDateString();
            $eventsByDay[$dayKey][] = [
                'kind' => 'delivery',
                'title' => 'DR '.($receipt->dr_number ?? '#'.$receipt->id),
                'badge_class' => 'asvi-cal-delivery',
                'detail_type' => 'Supplier Delivery',
                'detail_name' => $receipt->supplier->name ?? 'Supplier',
                'detail_status' => $receipt->is_direct_purchase ? 'Direct Purchase' : 'Main Store Receipt',
                'detail_dates' => $receipt->received_date->format('M j, Y'),
                'detail_meta' => $receipt->project ? 'Project: '.$receipt->project->name : ($receipt->remarks ?: 'DR '.($receipt->dr_number ?? '—')),
            ];
        }

        foreach ($projects as $project) {
            $pStart = $project->start_date ? $project->start_date->copy() : $project->end_date->copy();
            $pEnd = $project->end_date ? $project->end_date->copy() : $pStart->copy();

            $spanStart = $pStart->lt($monthStart) ? $monthStart->copy() : $pStart->copy();
            $spanEnd = $pEnd->gt($monthEnd) ? $monthEnd->copy() : $pEnd->copy();

            $badgeClass = match ($project->status) {
                Project::STATUS_ONGOING => 'asvi-cal-ongoing',
                Project::STATUS_FINISHED => 'asvi-cal-finished',
                default => 'asvi-cal-pending',
            };

            for ($cursor = $spanStart->copy(); $cursor->lte($spanEnd); $cursor->addDay()) {
                $dayKey = $cursor->toDateString();
                $eventsByDay[$dayKey][] = [
                    'kind' => 'project',
                    'title' => $project->name,
                    'badge_class' => $badgeClass,
                    'detail_type' => 'Project',
                    'detail_name' => "{$project->name} ({$project->code})",
                    'detail_status' => ucfirst($project->status),
                    'detail_dates' => ($project->start_date?->format('M j, Y') ?? '—').' → '.($project->end_date?->format('M j, Y') ?? '—'),
                    'detail_meta' => $project->location ?: ($project->description ?: 'No location specified'),
                ];
            }
        }

        foreach ($this->activity($monthStart, $monthEnd, $user) as $dayKey => $events) {
            foreach ($events as $event) {
                $eventsByDay[$dayKey][] = $event;
            }
        }
        ksort($eventsByDay);

        return [
            'currentMonth' => $currentMonth,
            'prevMonth' => $currentMonth->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $currentMonth->copy()->addMonth()->format('Y-m'),
            'eventsByDay' => $eventsByDay,
        ];
    }

    /** Logged activity in the month, by day, in the calendar's event shape. */
    private function activity(Carbon $monthStart, Carbon $monthEnd, User $user): array
    {
        $byDay = [];
        $kinds = array_keys(array_filter(ActivityLog::GROUPS, fn (string $group) => self::shows($user, $group)));
        if (! $user->canUse('rfqs')) {
            $kinds = array_diff($kinds, [ActivityLog::RFQ_SENT]);
        }
        $logs = ActivityLog::query()
            ->with('user:id,name')
            ->whereBetween('happened_at', [$monthStart->copy()->startOfDay(), $monthEnd->copy()->endOfDay()])
            ->whereIn('kind', $kinds)
            // Job orders: only those the account may open.
            ->where(fn ($q) => $q->where('subject_type', '!=', 'job_order')
                ->orWhereIn('subject_id', JobOrder::query()->visibleTo($user)->select('id')))
            ->orderBy('happened_at')
            ->get();
        $targets = ActivityLog::targets($logs, $user);

        foreach ($logs as $log) {
            $byDay[$log->happened_at->toDateString()][] = [
                'kind' => 'activity',
                'uid' => 'act'.$log->id,
                'title' => $log->title,
                'badge_class' => 'asvi-cal-'.$log->group(),
                'detail_type' => $log->label(),
                'detail_name' => $log->title,
                'detail_status' => $log->label(),
                'detail_dates' => $log->happened_at->format('M j, Y g:i A'),
                'detail_meta' => $log->details ?? '',
                'by' => $log->user?->name ?? '',
                'url' => $log->url($targets) ?? '',
            ];
        }

        return $byDay;
    }
}

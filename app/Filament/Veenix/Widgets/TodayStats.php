<?php

namespace App\Filament\Veenix\Widgets;

use App\Models\VeenixLead;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Counts at the top of Today. Shown only on the Today page. */
class TodayStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    /** Two small tiles per row on a phone, all five in one row on a laptop. */
    protected int|array|null $columns = ['default' => 2, 'md' => 3, 'xl' => 5];

    protected function getStats(): array
    {
        $start = today()->startOfDay();
        $end = today()->endOfDay();
        $active = fn () => VeenixLead::query()->active();

        $overdue = $active()->where(fn ($w) => $w->where('call_back_at', '<', $start)->orWhere('next_follow_up_at', '<', $start)->orWhere('demo_at', '<', $start))->count();
        $callbacks = $active()->whereBetween('call_back_at', [$start, $end])->count();
        $followUps = $active()->whereBetween('next_follow_up_at', [$start, $end])->count();
        $demos = $active()->whereBetween('demo_at', [$start, $end])->count();
        $new = $active()->where('stage', 'new')->where('priority', 'high')->count();

        return [
            Stat::make('Overdue', $overdue)->color($overdue ? 'danger' : 'gray')->description('Do these first'),
            Stat::make('Call-backs today', $callbacks)->color('warning')->description('At the time they asked'),
            Stat::make('Follow-ups today', $followUps)->color('primary'),
            Stat::make('Demos today', $demos)->color('success'),
            Stat::make('High priority, not contacted', $new)->description('Good next calls'),
        ];
    }
}

<?php

namespace App\Filament\Veenix\Pages;

use App\Filament\Veenix\Resources\VeenixLeadResource;
use App\Models\VeenixLead;
use Filament\Pages\Page;

/**
 * Board of open leads by stage. Each card opens the lead; stage changes go through the lead page or the
 * quick log, so the rules (call-back time, demo date, lost reason) are always asked for.
 */
class Pipeline extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-view-columns';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Pipeline';

    protected string $view = 'filament.veenix.pipeline';

    public bool $mine = false;

    public function getViewData(): array
    {
        $leads = VeenixLead::query()->active()->whereIn('stage', VeenixLead::OPEN_STAGES)
            ->when($this->mine, fn ($q) => $q->where('owner_id', auth()->id()))
            ->with('owner')
            ->orderByRaw("case priority when 'high' then 0 when 'medium' then 1 else 2 end")
            ->orderByDesc('review_count')
            ->limit(2000)->get()->groupBy('stage');

        return [
            'columns' => collect(VeenixLead::OPEN_STAGES)->mapWithKeys(fn ($s) => [$s => [
                'label' => VeenixLead::STAGES[$s],
                'leads' => $leads->get($s, collect()),
            ]]),
            'url' => fn (VeenixLead $l) => VeenixLeadResource::getUrl('edit', ['record' => $l]),
        ];
    }
}

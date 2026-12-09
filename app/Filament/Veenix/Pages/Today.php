<?php

namespace App\Filament\Veenix\Pages;

use App\Filament\Veenix\Actions\LeadActions;
use App\Filament\Veenix\Resources\VeenixLeadResource;
use App\Filament\Veenix\Widgets\TodayStats;
use App\Models\VeenixLead;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Home of the Veenix CRM: everything due today or overdue — call-backs, follow-ups and demos. */
class Today extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $routePath = '/';

    protected static ?int $navigationSort = -2;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-sun';

    protected static ?string $title = 'Today';

    protected string $view = 'filament.veenix.today';

    public static function getNavigationBadge(): ?string
    {
        $n = VeenixLead::query()->dueBy(today())->where('owner_id', auth()->id())->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    protected function getHeaderWidgets(): array
    {
        return [TodayStats::class];
    }

    public function getSubheading(): ?string
    {
        return now()->format('l, d M Y');
    }

    public function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->query(VeenixLead::query()->dueBy(today())->with('owner'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw(
                (DB::getDriverName() === 'sqlite' ? 'min' : 'least')
                ."(coalesce(call_back_at, '9999-12-31'), coalesce(next_follow_up_at, '9999-12-31'), coalesce(demo_at, '9999-12-31'))"
            ))
            ->emptyStateHeading('Nothing due today')
            ->emptyStateDescription('Pick a few High-priority leads that are not contacted yet and start there.')
            ->emptyStateIcon('heroicon-o-check-badge')
            ->columns([
                TextColumn::make('due')->label('When')->state(fn (VeenixLead $r) => $r->dueAt())
                    ->formatStateUsing(fn ($state) => $state ? ($state->isToday() ? $state->format('h:i A') : $state->format('d M')) : '—')
                    ->description(fn (VeenixLead $r) => static::reason($r))
                    ->color(fn (VeenixLead $r) => $r->dueAt()?->isPast() && ! $r->dueAt()?->isToday() ? 'danger' : ($r->dueAt()?->isPast() ? 'warning' : null))
                    ->weight('bold'),
                TextColumn::make('clinic_name')->label('Clinic')->wrap()->searchable()
                    ->description(fn (VeenixLead $r) => $r->areaLabel() ?: null),
                TextColumn::make('stage')->badge()
                    ->formatStateUsing(fn ($state) => VeenixLead::STAGES[$state] ?? $state)
                    ->color(fn ($state) => VeenixLead::STAGE_COLORS[$state] ?? 'gray'),
                TextColumn::make('owner.name')->label('Owner')->placeholder('—')->toggleable(),
            ])
            ->filters([
                Filter::make('mine')->label('Only my leads')->default()->query(fn (Builder $query) => $query->where('owner_id', auth()->id())),
            ])
            ->recordUrl(fn (VeenixLead $r) => VeenixLeadResource::getUrl('edit', ['record' => $r]))
            ->recordActions([
                LeadActions::call()->iconButton(),
                LeadActions::whatsapp('en')->iconButton(),
                LeadActions::quickLog()->button()->size('sm'),
                ActionGroup::make([
                    LeadActions::whatsapp('te'),
                    EditAction::make()->label('Open')->url(fn (VeenixLead $r) => VeenixLeadResource::getUrl('edit', ['record' => $r])),
                ]),
            ])
            ->paginated([25, 50, 100]);
    }

    public static function reason(VeenixLead $r): string
    {
        $end = today()->endOfDay();
        $parts = [];
        if ($r->call_back_at && $r->call_back_at->lte($end)) {
            $parts[] = 'Call back';
        }
        if ($r->demo_at && $r->demo_at->lte($end)) {
            $parts[] = 'Demo';
        }
        if ($r->next_follow_up_at && $r->next_follow_up_at->lte($end)) {
            $parts[] = 'Follow up';
        }
        $label = implode(' + ', $parts);

        return ($r->dueAt()?->lt(today()) ? 'Overdue · ' : '').$label;
    }
}

<?php

namespace App\Filament\Veenix\Pages;

use App\Filament\Veenix\Resources\VeenixLeadResource;
use App\Models\VeenixSweepRun;
use App\Services\Veenix\ClinicSweep;
use App\Services\Veenix\PlacesClient;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

/**
 * Start a Google Maps clinic sweep for an area and watch it run. The sweep itself runs on the server in the
 * background (vx:sweep-queued, every minute), so this page can be closed. Admins only: it uses paid lookups.
 */
class FindClinics extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Find clinics';

    protected static ?string $title = 'Find clinics on Google Maps';

    protected static ?string $slug = 'find-clinics';

    protected string $view = 'filament.veenix.find-clinics';

    public static function canAccess(array $parameters = []): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function getSubheading(): ?string
    {
        return 'Pick an area and start. It runs on the server in the background — you can close this page. New clinics appear in Leads.';
    }

    public function getViewData(): array
    {
        $used = VeenixSweepRun::usedThisMonth();

        return [
            'configured' => filled(config('services.google_places.key')),
            'usage' => [
                ['label' => 'Place checks this month', 'used' => $used['details_pro'], 'free' => PlacesClient::FREE_PER_MONTH['details_pro']],
                ['label' => 'Phone lookups this month', 'used' => $used['details_enterprise'], 'free' => PlacesClient::FREE_PER_MONTH['details_enterprise']],
            ],
            'busy' => VeenixSweepRun::whereIn('status', ['queued', 'running', 'stopping'])->exists(),
        ];
    }

    /** Area options grouped by wave, with when each was last swept. */
    public static function areaOptions(): array
    {
        $last = VeenixSweepRun::where('status', 'finished')->selectRaw('area, max(finished_at) as at')->groupBy('area')->pluck('at', 'area');
        $waves = [0 => 'Test', 1 => 'Wave 1 – Hyderabad', 2 => 'Wave 2 – Telangana towns', 3 => 'Wave 3 – Andhra Pradesh cities'];
        $out = [];
        foreach (config('veenix_sweep.areas') as $key => $a) {
            $when = isset($last[$key]) ? ' — last done '.Carbon::parse($last[$key])->format('d M Y') : '';
            $out[$waves[$a['wave']] ?? 'Other'][$key] = $a['name'].$when;
        }

        return $out;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('start')->label('Start a sweep')->icon('heroicon-o-play')
                ->disabled(fn () => ! config('services.google_places.key'))
                ->modalHeading('Find clinics in an area')
                ->modalSubmitActionLabel('Start')
                ->schema([
                    Select::make('area')->options(fn () => static::areaOptions())->required()->searchable()->live(),
                    Select::make('term_set')->label('What to look for')->required()
                        ->options(collect(config('veenix_sweep.term_sets'))->map(fn ($s) => $s['label'])->all())
                        ->default(config('veenix_sweep.default_term_set')),
                    Select::make('owner_id')->label('Owner of new leads')->options(fn () => VeenixLeadResource::ownerOptions())->default(fn () => auth()->id())->required(),
                    Text::make(function ($get) {
                        if (! $get('area')) {
                            return 'A first run of a city usually adds a few hundred clinics. Searching is free; each new place costs one check and each clinic one phone lookup, both within Google\'s free monthly amount for normal use.';
                        }
                        $cells = count(ClinicSweep::cells(ClinicSweep::area($get('area'))));
                        $terms = count(ClinicSweep::terms($get('term_set')));

                        return "About {$cells} map squares × {$terms} searches to start (free). Places already checked in earlier runs are not paid for again.";
                    }),
                ])
                ->action(function (array $data) {
                    if (VeenixSweepRun::where('area', $data['area'])->whereIn('status', ['queued', 'running', 'stopping'])->exists()) {
                        Notification::make()->title('This area is already queued or running')->warning()->send();

                        return;
                    }
                    VeenixSweepRun::create([
                        'area' => $data['area'], 'status' => 'queued', 'user_id' => auth()->id(),
                        'options' => ['term_set' => $data['term_set'], 'owner_id' => (int) $data['owner_id']],
                    ]);
                    Notification::make()->title('Sweep queued')->body('It starts within a minute. You will get a Telegram/email message when it finishes.')->success()->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(VeenixSweepRun::query()->with('user'))
            ->defaultSort('id', 'desc')
            ->poll('5s')
            ->stackedOnMobile()
            ->emptyStateHeading('No sweeps yet')
            ->emptyStateDescription('Start with "Hyderabad test" to check the results, then Hyderabad, then the towns.')
            ->columns([
                TextColumn::make('area')->label('Area')->weight('bold')
                    ->formatStateUsing(fn (VeenixSweepRun $record) => $record->areaName())
                    ->description(fn (VeenixSweepRun $record) => ($record->started_at ?? $record->created_at)->format('d M Y, h:i A').($record->user ? ' · '.$record->user->name : '')),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => VeenixSweepRun::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['queued' => 'gray', 'running' => 'warning', 'stopping' => 'warning', 'stopped' => 'gray', 'finished' => 'success', 'failed' => 'danger'][$state] ?? 'gray')
                    ->description(fn (VeenixSweepRun $record) => in_array($record->status, ['running', 'stopping'], true) ? (VeenixSweepRun::PHASES[$record->phase] ?? null) : null),
                TextColumn::make('progress')->label('Progress')->wrap()->extraAttributes(['style' => 'min-width: 14rem'])
                    ->state(fn (VeenixSweepRun $record) => $record->progressLine())
                    ->description(fn (VeenixSweepRun $record) => $record->message),
                TextColumn::make('added')->label('Clinics added')
                    ->state(fn (VeenixSweepRun $record) => $record->stats['imported'] ?? 0)->numeric(),
                TextColumn::make('estimated_cost_usd')->label('Lookups')
                    ->state(fn (VeenixSweepRun $record) => ($record->requests['details_pro'] ?? 0) + ($record->requests['details_enterprise'] ?? 0))
                    ->numeric()
                    ->description(fn (VeenixSweepRun $record) => $record->estimated_cost_usd > 0 ? '≈ $'.number_format($record->estimated_cost_usd, 2).' if beyond free' : null),
            ])
            ->recordActions([
                Action::make('stop')->label('Stop')->icon('heroicon-o-stop')->color('danger')->button()->size('sm')
                    ->visible(fn (VeenixSweepRun $record) => in_array($record->status, ['queued', 'running'], true))
                    ->requiresConfirmation()->modalDescription('It stops after the current step. Continue later picks up where it left off without paying twice.')
                    ->action(fn (VeenixSweepRun $record) => $record->update($record->status === 'queued'
                        ? ['status' => 'stopped', 'message' => 'Cancelled before it started.', 'finished_at' => now()]
                        : ['status' => 'stopping'])),
                Action::make('continue')->label('Continue')->icon('heroicon-o-play')->button()->size('sm')
                    ->visible(fn (VeenixSweepRun $record) => in_array($record->status, ['stopped', 'failed'], true)
                        && ! VeenixSweepRun::where('area', $record->area)->where('id', '>', $record->id)->exists())
                    ->action(function (VeenixSweepRun $record) {
                        VeenixSweepRun::create([
                            'area' => $record->area, 'status' => 'queued', 'user_id' => auth()->id(),
                            'options' => array_merge((array) $record->options, ['find' => ! ($record->stats['find_done'] ?? false)]),
                        ]);
                        Notification::make()->title('Queued to continue')->success()->send();
                    }),
                Action::make('leads')->label('See leads')->icon('heroicon-o-building-storefront')->link()
                    ->visible(fn (VeenixSweepRun $record) => ($record->stats['imported'] ?? 0) > 0 && $record->vx_import_id)
                    ->url(fn (VeenixSweepRun $record) => VeenixLeadResource::getUrl('index').'?filters[source][value]=google_sweep'),
            ]);
    }
}

<?php

namespace App\Filament\Veenix\Resources;

use App\Filament\RelationManagers\ActivitiesRelationManager;
use App\Filament\RelationManagers\TasksRelationManager;
use App\Filament\Veenix\Actions\LeadActions;
use App\Filament\Veenix\RelationManagers\ContactsRelationManager;
use App\Filament\Veenix\Resources\VeenixLeadResource\Pages;
use App\Models\User;
use App\Models\VeenixLead;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class VeenixLeadResource extends Resource
{
    protected static ?string $model = VeenixLead::class;

    protected static ?string $modelLabel = 'lead';

    protected static ?string $navigationLabel = 'Leads';

    protected static ?string $slug = 'leads';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'clinic_name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['clinic_name', 'phone', 'locality', 'city'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Clinic')->columnSpan(2)->columns(2)->schema([
                TextInput::make('clinic_name')->required()->maxLength(190)->columnSpanFull(),
                Select::make('clinic_type')->options(VeenixLead::TYPES)->required()->default('dental'),
                Select::make('segment')->options(VeenixLead::SEGMENTS)->required()->default('independent'),
                TextInput::make('phone')->tel()->maxLength(20)
                    ->live(onBlur: true)
                    ->helperText(function (?string $state, ?VeenixLead $record) {
                        $p = VeenixLead::normalisePhone($state);
                        if (! $p) {
                            return null;
                        }
                        $dupe = VeenixLead::where('phone', $p)->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->first();

                        return $dupe ? '⚠ Already in CRM: '.$dupe->clinic_name.' ('.$dupe->areaLabel().')' : null;
                    }),
                TextInput::make('website')->maxLength(190),
                TextInput::make('locality')->placeholder('KPHB 5th Phase'),
                Toggle::make('no_whatsapp')->label('Not on WhatsApp')->helperText('Turn off if they join WhatsApp later.'),
                TextInput::make('city')->placeholder('Hyderabad'),
                TextInput::make('district'),
                Select::make('state')->options(VeenixLead::STATES)->default('telangana')->required(),
                Textarea::make('address')->rows(2)->columnSpanFull(),
                TextInput::make('maps_url')->label('Google Maps link')->url()->maxLength(500)->columnSpanFull(),
                TextInput::make('doctors_count')->label('Doctors')->numeric()->minValue(0),
                TextInput::make('branches_count')->label('Branches')->numeric()->minValue(0),
                Select::make('current_software')->options(VeenixLead::SOFTWARE)->live(),
                TextInput::make('current_software_other')->label('Which software?')
                    ->visible(fn (Get $get) => $get('current_software') === 'other'),
                Select::make('plan_interest')->label('Plan interest')->options(VeenixLead::PLANS),
                TextInput::make('rating')->numeric()->minValue(0)->maxValue(5)->step(0.1),
                TextInput::make('review_count')->label('Google reviews')->numeric()->minValue(0),
            ]),
            Section::make('Sales')->columnSpan(1)->schema([
                Select::make('stage')->options(VeenixLead::STAGES)->required()->default('new')->live(),
                DateTimePicker::make('call_back_at')->label('Call back on')->native(false)->seconds(false)
                    ->required(fn (Get $get) => $get('stage') === 'call_back'),
                DateTimePicker::make('demo_at')->label('Demo on')->native(false)->seconds(false)
                    ->required(fn (Get $get) => $get('stage') === 'demo_booked'),
                DateTimePicker::make('next_follow_up_at')->label('Next follow-up')->native(false)->seconds(false),
                Select::make('lost_reason')->options(VeenixLead::LOST_REASONS)
                    ->visible(fn (Get $get) => $get('stage') === 'lost')->required(fn (Get $get) => $get('stage') === 'lost'),
                TextInput::make('lost_reason_other')->label('Lost – details')->visible(fn (Get $get) => $get('stage') === 'lost'),
                Select::make('priority')->options(VeenixLead::PRIORITIES)->default('medium')->required(),
                Select::make('owner_id')->label('Owner')->options(fn () => static::ownerOptions())->default(fn () => auth()->id()),
                Select::make('source')->options(VeenixLead::SOURCES)->default('other')->required(),
                TextInput::make('partner_name')->label('Partner / referred by'),
                Textarea::make('notes')->rows(4),
                Toggle::make('do_not_contact')->label('Do not contact')
                    ->helperText('Hides this clinic everywhere and blocks re-import of its number.'),
            ]),
            Section::make('WhatsApp opener')->columnSpanFull()->collapsed()->schema([
                Textarea::make('opener_en')->hiddenLabel()->rows(4)
                    ->helperText('Sent by the WhatsApp button. Written automatically from CRM settings; edit it here for this clinic only.'),
            ]),
            Section::make('Where this lead came from')->columnSpanFull()->collapsed()->columns(3)->visibleOn('edit')->schema([
                TextEntry::make('created_at')->label('Added')->dateTime('d M Y, h:i A'),
                TextEntry::make('import.file_name')->label('Import file')->placeholder('—'),
                TextEntry::make('google_place_id')->label('Google place ID')->placeholder('—')->limit(30),
                TextEntry::make('utm_source')->placeholder('—'),
                TextEntry::make('utm_campaign')->label('Campaign')->placeholder('—'),
                TextEntry::make('utm_term')->label('Keyword')->placeholder('—'),
                TextEntry::make('gclid')->label('Google click ID')->placeholder('—')->limit(30),
                TextEntry::make('fbclid')->label('Facebook click ID')->placeholder('—')->limit(30),
            ]),
        ]);
    }

    public static function ownerOptions(): array
    {
        return User::query()->where(fn ($q) => $q->where('role', 'admin')->orWhere('role', 'veenix_sales')->orWhere('veenix_access', true))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->modifyQueryUsing(fn (Builder $query) => $query->with('owner'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw("case priority when 'high' then 0 when 'medium' then 1 else 2 end")->orderByDesc('review_count'))
            ->columns([
                TextColumn::make('clinic_name')->label('Clinic')->searchable()->sortable()->weight('bold')->wrap()
                    ->extraAttributes(['style' => 'min-width: 14rem'])
                    ->description(fn (VeenixLead $r) => trim(($r->areaLabel() ?: '—').' · '.(VeenixLead::TYPES[$r->clinic_type] ?? $r->clinic_type), ' ·')),
                TextColumn::make('stage')->badge()->sortable()
                    ->formatStateUsing(fn ($state) => VeenixLead::STAGES[$state] ?? $state)
                    ->color(fn ($state) => VeenixLead::STAGE_COLORS[$state] ?? 'gray'),
                TextColumn::make('priority')->badge()->sortable()
                    ->formatStateUsing(fn ($state) => VeenixLead::PRIORITIES[$state] ?? $state)
                    ->color(fn ($state) => ['high' => 'success', 'medium' => 'warning', 'low' => 'gray'][$state] ?? 'gray'),
                TextColumn::make('due')->label('Next')->state(fn (VeenixLead $r) => $r->dueAt())
                    ->dateTime('d M, h:i A')->placeholder('—')
                    ->color(fn (VeenixLead $r) => $r->dueAt()?->isPast() ? 'danger' : null),
                TextColumn::make('phone')->searchable()->toggleable()
                    ->formatStateUsing(fn (?string $state) => $state && preg_match('/^\+91(\d{5})(\d{5})$/', $state, $m) ? '+91 '.$m[1].' '.$m[2] : $state),
                TextColumn::make('review_count')->label('Reviews')->numeric()->sortable()->toggleable()
                    ->description(fn (VeenixLead $r) => $r->rating ? $r->rating.' ★' : null),
                TextColumn::make('owner.name')->label('Owner')->placeholder('—')->toggleable(),
                TextColumn::make('city')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('district')->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source')->formatStateUsing(fn ($state) => VeenixLead::SOURCES[$state] ?? $state)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('current_software')->label('Software')->formatStateUsing(fn ($state) => VeenixLead::SOFTWARE[$state] ?? $state)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Added')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filtersFormColumns(3)
            ->filters([
                TernaryFilter::make('show')->label('Show')
                    ->placeholder('Active leads')->trueLabel('Archived & do-not-contact')->falseLabel('Everything')
                    ->queries(
                        true: fn (Builder $query) => $query->where(fn ($w) => $w->whereNotNull('archived_at')->orWhere('do_not_contact', true)),
                        false: fn (Builder $query) => $query,
                        blank: fn (Builder $query) => $query->active(),
                    ),
                SelectFilter::make('stage')->options(VeenixLead::STAGES)->multiple(),
                SelectFilter::make('priority')->options(VeenixLead::PRIORITIES)->multiple(),
                SelectFilter::make('clinic_type')->label('Type')->options(VeenixLead::TYPES)->multiple(),
                SelectFilter::make('state')->options(VeenixLead::STATES)->multiple(),
                SelectFilter::make('city')->options(fn () => VeenixLead::query()->whereNotNull('city')->distinct()->orderBy('city')->pluck('city', 'city')->all())->searchable()->multiple(),
                SelectFilter::make('district')->options(fn () => VeenixLead::query()->whereNotNull('district')->distinct()->orderBy('district')->pluck('district', 'district')->all())->searchable()->multiple(),
                SelectFilter::make('locality')->label('Area')->options(fn () => VeenixLead::query()->whereNotNull('locality')->where('locality', '!=', '')->distinct()->orderBy('locality')->pluck('locality', 'locality')->all())->searchable()->multiple(),
                SelectFilter::make('reviews')->label('Reviews')->options(['20' => '20+', '50' => '50+', '100' => '100+', '300' => '300+', '1000' => '1,000+'])
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->where('review_count', '>=', (int) $data['value']) : $query),
                SelectFilter::make('rating')->label('Rating')->options(['4.0' => '4.0★ and above', '4.5' => '4.5★ and above', '4.8' => '4.8★ and above'])
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->where('rating', '>=', (float) $data['value']) : $query),
                TernaryFilter::make('no_whatsapp')->label('On WhatsApp')->trueLabel('Not on WhatsApp')->falseLabel('On WhatsApp'),
                TernaryFilter::make('is_mobile')->label('Mobile number (WhatsApp)')->trueLabel('Mobile only')->falseLabel('Landline only'),
                SelectFilter::make('contacted')->label('Last contacted')->options([
                    'never' => 'Never contacted',
                    '7' => 'Not in last 7 days',
                    '14' => 'Not in last 14 days',
                    'week' => 'Contacted this week',
                ])->query(function (Builder $query, array $data) {
                    $v = $data['value'] ?? null;
                    $touch = fn ($q) => $q->whereIn('type', ['call', 'whatsapp', 'visit', 'email']);
                    return match ($v) {
                        'never' => $query->whereDoesntHave('activities', $touch),
                        '7', '14' => $query->whereDoesntHave('activities', fn ($q) => $touch($q)->where('happened_at', '>=', now()->subDays((int) $v))),
                        'week' => $query->whereHas('activities', fn ($q) => $touch($q)->where('happened_at', '>=', now()->subDays(7))),
                        default => $query,
                    };
                }),
                Filter::make('unassigned')->label('Unassigned only')->query(fn (Builder $query) => $query->whereNull('owner_id')),
                SelectFilter::make('owner_id')->label('Owner')->options(fn () => static::ownerOptions()),
                SelectFilter::make('source')->options(VeenixLead::SOURCES),
                Filter::make('due')->label('Due today or overdue')->query(fn (Builder $query) => $query->dueBy(today())),
                Filter::make('mine')->label('My leads')->query(fn (Builder $query) => $query->where('owner_id', auth()->id())),
                Filter::make('possible_duplicate')->label('Possible duplicates')->query(fn (Builder $query) => $query->where('possible_duplicate', true)),
            ])
            ->recordActions([
                LeadActions::whatsapp()->iconButton(),
                LeadActions::markSent()->iconButton(),
                LeadActions::notOnWhatsapp()->iconButton(),
                LeadActions::call()->iconButton(),
                LeadActions::quickLog()->iconButton(),
                ActionGroup::make([
                    EditAction::make()->label('Open'),
                ]),
            ])
            ->recordUrl(fn (VeenixLead $r) => static::getUrl('edit', ['record' => $r]))
            ->toolbarActions([
                BulkAction::make('assign')->label('Assign owner')->icon('heroicon-o-user')
                    ->schema([Select::make('owner_id')->label('Owner')->options(fn () => static::ownerOptions())->required()])
                    ->action(fn (Collection $records, array $data) => $records->each->update(['owner_id' => $data['owner_id']])),
                BulkAction::make('priority')->label('Set priority')->icon('heroicon-o-flag')
                    ->schema([Select::make('priority')->options(VeenixLead::PRIORITIES)->required()])
                    ->action(fn (Collection $records, array $data) => $records->each->update(['priority' => $data['priority']])),
                BulkAction::make('archive')->label('Archive')->icon('heroicon-o-archive-box')->color('gray')
                    ->requiresConfirmation()->modalDescription('Archived leads are hidden from lists but kept. Nothing is deleted.')
                    ->action(fn (Collection $records) => $records->each->update(['archived_at' => now()])),
                BulkAction::make('unarchive')->label('Restore from archive')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->action(fn (Collection $records) => $records->each->update(['archived_at' => null])),
            ]);
    }

    public static function getNavigationBadge(): ?string
    {
        $n = VeenixLead::query()->active()->where('stage', 'new')->count();

        return $n ? (string) $n : null;
    }

    public static function getRelations(): array
    {
        return [
            ActivitiesRelationManager::class,
            ContactsRelationManager::class,
            TasksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVeenixLeads::route('/'),
            'create' => Pages\CreateVeenixLead::route('/create'),
            'edit' => Pages\EditVeenixLead::route('/{record}/edit'),
        ];
    }
}

<?php

namespace App\Filament\Veenix\Pages;

use App\Filament\Veenix\Resources\VeenixLeadResource;
use App\Models\VeenixImport;
use App\Models\VeenixLead;
use App\Services\Veenix\LeadImporter;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;

/** Upload a CSV (Google Maps sweep output or the old lead tracker) and add its clinics, skipping duplicates. */
class ImportLeads extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Import';

    protected static ?string $title = 'Import clinics from CSV';

    protected static ?string $slug = 'import';

    protected string $view = 'filament.veenix.import';

    public ?array $data = [];

    public ?int $lastImportId = null;

    public function mount(): void
    {
        $this->form->fill(['source' => 'google_sweep', 'state' => 'telangana', 'owner_id' => auth()->id()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->columns(2)->schema([
                FileUpload::make('file')->label('CSV file')->required()->columnSpanFull()
                    ->disk('local')->directory('veenix-imports')->visibility('private')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv'])
                    ->maxSize(10240)->storeFileNamesIn('original_name')
                    ->helperText('Headings like Clinic, Phone, Type, Area, City, District, State, Rating, Reviews, Priority, Status, Address, Place ID, Maps URL, WhatsApp opener. Order does not matter. Export Google Sheets / Excel as CSV first.'),
                Select::make('source')->options(VeenixLead::SOURCES)->required(),
                Select::make('owner_id')->label('Owner of new leads')->options(fn () => VeenixLeadResource::ownerOptions())->required(),
                TextInput::make('city')->label('City (if the file has none)')->placeholder('Hyderabad'),
                TextInput::make('district')->label('District (if the file has none)'),
                Select::make('state')->label('State (if the file has none)')->options(VeenixLead::STATES)->required(),
            ]),
        ]);
    }

    public function import(): void
    {
        $data = $this->form->getState();
        $path = Storage::disk('local')->path($data['file']);

        $import = LeadImporter::import($path, [
            'source' => $data['source'], 'owner_id' => (int) $data['owner_id'], 'city' => $data['city'] ?? null,
            'district' => $data['district'] ?? null, 'state' => $data['state'],
            'file_name' => $data['original_name'] ?? basename($data['file']), 'user_id' => auth()->id(),
        ]);
        Storage::disk('local')->delete($data['file']);

        $this->lastImportId = $import->id;
        $this->form->fill(['source' => $data['source'], 'state' => $data['state'], 'owner_id' => $data['owner_id'], 'city' => $data['city'] ?? null, 'district' => $data['district'] ?? null]);

        Notification::make()
            ->title("Added {$import->created_count} clinics")
            ->body("{$import->rows_read} rows read · {$import->skipped_count} skipped as duplicates · {$import->flagged_count} flagged to check".($import->errors ? ' · '.count($import->errors).' errors' : ''))
            ->{$import->errors && ! $import->created_count ? 'danger' : 'success'}()
            ->persistent()->send();
    }

    public function getViewData(): array
    {
        return [
            'last' => $this->lastImportId ? VeenixImport::find($this->lastImportId) : null,
            'recent' => VeenixImport::with('user')->latest()->limit(10)->get(),
        ];
    }
}

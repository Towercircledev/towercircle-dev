<?php

namespace App\Filament\Veenix\Pages;

use App\Models\Setting;
use App\Services\Veenix\Openers;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** WhatsApp opener templates and CRM defaults. Saved in settings key "veenix_crm". */
class CrmSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'CRM settings';

    protected static ?string $title = 'CRM settings';

    protected static ?string $slug = 'settings';

    protected string $view = 'filament.pages.settings-form';

    public ?array $data = [];

    public function mount(): void
    {
        $saved = (array) Setting::get('veenix_crm', []);
        $defaults = ['sender_name' => 'Nikhil', 'not_now_days' => 60, 'whatsapp_open' => 'app'];
        foreach (Openers::DEFAULTS as $k => $v) {
            $defaults['opener_'.$k] = $v;
        }
        $this->form->fill(array_filter($saved, fn ($v) => $v !== null && $v !== '') + $defaults);
    }

    public function form(Schema $schema): Schema
    {
        $help = 'You can use {clinic}, {area}, {reviews}, {rating}, {sender} and {hook}: a line that mentions the clinic\'s Google reviews or area.';

        return $schema->statePath('data')->components([
            Section::make('Defaults')->columns(2)->schema([
                TextInput::make('sender_name')->label('Your name in openers')->required()->maxLength(40),
                Select::make('whatsapp_open')->label('WhatsApp button opens')->options([
                    'app' => 'WhatsApp app directly (no extra page)',
                    'web' => 'WhatsApp Web in the browser',
                    'link' => 'wa.me page (asks app or web each time)',
                ])->default('app')->required()
                    ->helperText('Pick "app" if WhatsApp Desktop is installed on the computer (and on phones).'),
                TextInput::make('not_now_days')->label('"Not now" comes back after (days)')->numeric()->minValue(7)->maxValue(365)->required(),
            ]),
            Section::make('WhatsApp openers')->description($help)->schema([
                Textarea::make('opener_en_dental')->label('Dental clinics')->rows(4)->required(),
                Textarea::make('opener_en_general')->label('Multi-speciality and other clinics')->rows(4)->required(),
            ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $data['not_now_days'] = (int) $data['not_now_days'];
        Setting::put('veenix_crm', $data);
        Notification::make()->title('Saved')->body('New leads use these openers. Existing leads keep theirs (edit them on the lead page).')->success()->send();
    }
}

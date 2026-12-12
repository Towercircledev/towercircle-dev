<?php

namespace App\Filament\Veenix\Actions;

use App\Models\Activity;
use App\Models\VeenixLead;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Carbon;

/** The one-tap actions used on the Today list, the leads table and the lead page. */
class LeadActions
{
    public static function call(): Action
    {
        return Action::make('call')->label('Call')->icon('heroicon-o-phone')->color('gray')
            ->url(fn (VeenixLead $record) => $record->telUrl())
            ->visible(fn (VeenixLead $record) => (bool) $record->phone);
    }

    public static function whatsapp(): Action
    {
        return Action::make('whatsapp_en')
            ->label('WhatsApp')
            ->icon('heroicon-o-chat-bubble-left-right')->color('success')
            ->url(fn (VeenixLead $record) => $record->whatsappUrl(), VeenixLead::whatsappOpenMode() !== 'app')
            ->visible(fn (VeenixLead $record) => $record->is_mobile && ! $record->no_whatsapp);
    }

    /** One tap after sending the WhatsApp: logs it, marks the lead Contacted, follow-up in 2 days. */
    public static function markSent(): Action
    {
        return Action::make('markSent')->label('Mark as contacted')
            ->icon('heroicon-o-check-circle')->color('success')
            ->tooltip('WhatsApp sent: mark as contacted (follow up in 2 days)')
            ->visible(fn (VeenixLead $record) => $record->stage === 'new')
            ->action(function (VeenixLead $record) {
                static::applyLog($record, [
                    'type' => 'whatsapp', 'body' => 'WhatsApp message and video sent.',
                    'next' => 'follow_up', 'next_follow_up_at' => now()->addDays(2)->setTime(11, 0)->toDateTimeString(),
                ]);
                Notification::make()->title($record->clinic_name.': contacted')->success()->send();
            });
    }

    /** WhatsApp said "isn't on WhatsApp": move the lead to the call list. */
    public static function notOnWhatsapp(): Action
    {
        return Action::make('notOnWhatsapp')->label('Not on WhatsApp')
            ->icon('heroicon-o-no-symbol')->color('danger')
            ->tooltip('Number is not on WhatsApp: move to the call list')
            ->requiresConfirmation()
            ->modalHeading(fn (VeenixLead $record) => $record->clinic_name.': not on WhatsApp?')
            ->modalDescription('It moves to the "Not on WhatsApp" tab so you can call instead.')
            ->modalSubmitActionLabel('Yes, not on WhatsApp')
            ->visible(fn (VeenixLead $record) => $record->is_mobile && ! $record->no_whatsapp)
            ->action(function (VeenixLead $record) {
                $record->update(['no_whatsapp' => true]);
                $record->activities()->create(['type' => 'note', 'body' => 'Number is not on WhatsApp.', 'user_id' => auth()->id()]);
                Notification::make()->title('Moved to "Not on WhatsApp"')->success()->send();
            });
    }

    /** Log a call / WhatsApp / visit and set what happens next, in one step. */
    public static function quickLog(): Action
    {
        return Action::make('quickLog')->label('Log')->icon('heroicon-o-pencil-square')->color('primary')
            ->modalHeading(fn (VeenixLead $record) => 'Log: '.$record->clinic_name)
            ->modalWidth('lg')
            ->schema([
                Grid::make(2)->schema([
                    Select::make('type')->options([
                        'call' => 'Call', 'whatsapp' => 'WhatsApp', 'visit' => 'Clinic visit', 'demo' => 'Demo',
                        'email' => 'Email', 'note' => 'Note',
                    ])->default('call')->required(),
                    Select::make('outcome')->options(Activity::OUTCOMES)->placeholder('—'),
                ]),
                Textarea::make('body')->label('What happened')->rows(3)
                    ->placeholder('e.g. Spoke to Dr. Rao – uses KiviHealth, renewal in March, call back Wednesday 11am'),
                Radio::make('next')->label('Next step')->inline()->live()->default('follow_up')->options([
                    'follow_up' => 'Follow up', 'call_back' => 'Call back at…', 'demo_booked' => 'Book demo',
                    'stage' => 'Change stage', 'none' => 'Nothing',
                ]),
                DateTimePicker::make('next_follow_up_at')->label('Follow up on')->native(false)->seconds(false)
                    ->default(fn () => now()->addDays(2)->setTime(11, 0))
                    ->visible(fn (Get $get) => $get('next') === 'follow_up')->required(fn (Get $get) => $get('next') === 'follow_up'),
                DateTimePicker::make('call_back_at')->label('Call back on')->native(false)->seconds(false)
                    ->visible(fn (Get $get) => $get('next') === 'call_back')->required(fn (Get $get) => $get('next') === 'call_back'),
                DateTimePicker::make('demo_at')->label('Demo on')->native(false)->seconds(false)
                    ->visible(fn (Get $get) => $get('next') === 'demo_booked')->required(fn (Get $get) => $get('next') === 'demo_booked'),
                Select::make('stage')->options(VeenixLead::STAGES)->live()
                    ->visible(fn (Get $get) => $get('next') === 'stage')->required(fn (Get $get) => $get('next') === 'stage'),
                Select::make('lost_reason')->options(VeenixLead::LOST_REASONS)
                    ->visible(fn (Get $get) => $get('next') === 'stage' && $get('stage') === 'lost')
                    ->required(fn (Get $get) => $get('next') === 'stage' && $get('stage') === 'lost'),
                TextInput::make('lost_reason_other')->label('Details')
                    ->visible(fn (Get $get) => $get('next') === 'stage' && $get('stage') === 'lost'),
            ])
            ->action(function (VeenixLead $record, array $data) {
                static::applyLog($record, $data);
                Notification::make()->title('Saved')->success()->send();
            });
    }

    /** Shared by the quick log modal and the tests. */
    public static function applyLog(VeenixLead $lead, array $data): void
    {
        $lead->activities()->create([
            'type' => $data['type'] ?? 'note',
            'outcome' => $data['outcome'] ?? null,
            'body' => filled($data['body'] ?? null) ? $data['body'] : (Activity::OUTCOMES[$data['outcome'] ?? ''] ?? 'Logged'),
            'user_id' => auth()->id(),
            'happened_at' => now(),
        ]);

        // What was due has now been done.
        $updates = [];
        foreach (['call_back_at', 'next_follow_up_at'] as $f) {
            if ($lead->{$f} && $lead->{$f}->lte(now()->endOfDay())) {
                $updates[$f] = null;
            }
        }

        switch ($data['next'] ?? 'none') {
            case 'follow_up':
                $updates['next_follow_up_at'] = Carbon::parse($data['next_follow_up_at']);
                break;
            case 'call_back':
                $updates['call_back_at'] = Carbon::parse($data['call_back_at']);
                $updates['stage'] = 'call_back';
                break;
            case 'demo_booked':
                $updates['demo_at'] = Carbon::parse($data['demo_at']);
                $updates['stage'] = 'demo_booked';
                break;
            case 'stage':
                $updates['stage'] = $data['stage'];
                if ($data['stage'] === 'lost') {
                    $updates['lost_reason'] = $data['lost_reason'] ?? null;
                    $updates['lost_reason_other'] = $data['lost_reason_other'] ?? null;
                }
                if ($data['stage'] === 'demo_done' && $lead->demo_at?->isPast()) {
                    $updates['demo_at'] = null;
                }
                break;
        }

        if (! isset($updates['stage']) && $lead->stage === 'new' && in_array($data['type'] ?? '', ['call', 'whatsapp', 'visit', 'email'], true)) {
            $updates['stage'] = ($data['outcome'] ?? null) === 'interested' ? 'replied' : 'contacted';
        }
        if (($data['outcome'] ?? null) === 'wrong_number') {
            $updates['notes'] = trim(($lead->notes ? $lead->notes."\n" : '').'Wrong number on '.now()->format('d M Y'));
        }

        $lead->fill($updates)->save();
    }
}

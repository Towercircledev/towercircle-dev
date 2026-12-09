<?php

namespace App\Filament\Veenix\RelationManagers;

use App\Models\VeenixContact;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** People at the clinic: owner doctor, manager, receptionist… */
class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    protected static string|\BackedEnum|null $icon = 'heroicon-o-users';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(120)->placeholder('Dr. Anil Kumar'),
            Select::make('role')->options(VeenixContact::ROLES)->default('owner_doctor')->required(),
            TextInput::make('phone')->tel()->maxLength(20),
            TextInput::make('whatsapp')->label('WhatsApp (if different)')->tel()->maxLength(20),
            TextInput::make('email')->email()->maxLength(190),
            Toggle::make('is_decision_maker')->label('Decision maker')->inline(false),
            Textarea::make('notes')->rows(2)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->weight('bold')->description(fn (VeenixContact $c) => VeenixContact::ROLES[$c->role] ?? $c->role),
                TextColumn::make('phone')->placeholder('—'),
                IconColumn::make('is_decision_maker')->label('Decides')->boolean(),
            ])
            ->headerActions([CreateAction::make()->label('Add contact')])
            ->recordActions([
                Action::make('wa')->label('')->icon('heroicon-o-chat-bubble-left-right')->color('success')->tooltip('WhatsApp')
                    ->url(fn (VeenixContact $c) => ($n = $c->whatsapp ?: $c->phone) ? 'https://wa.me/'.ltrim($n, '+') : null, true)
                    ->visible(fn (VeenixContact $c) => (bool) ($c->whatsapp ?: $c->phone)),
                Action::make('tel')->label('')->icon('heroicon-o-phone')->color('gray')->tooltip('Call')
                    ->url(fn (VeenixContact $c) => $c->phone ? 'tel:'.$c->phone : null)->visible(fn (VeenixContact $c) => (bool) $c->phone),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ]);
    }

    public function isReadOnly(): bool
    {
        return false;
    }
}

<?php

namespace App\Filament\Veenix\Resources\VeenixLeadResource\Pages;

use App\Filament\Veenix\Actions\LeadActions;
use App\Filament\Veenix\Resources\VeenixLeadResource;
use App\Models\VeenixLead;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\EditRecord;

class EditVeenixLead extends EditRecord
{
    protected static string $resource = VeenixLeadResource::class;

    public function getTitle(): string
    {
        return $this->record->clinic_name;
    }

    public function getSubheading(): ?string
    {
        $r = $this->record;

        return collect([
            $r->areaLabel(),
            VeenixLead::STAGES[$r->stage] ?? $r->stage,
            $r->dueAt() ? 'Next: '.$r->dueAt()->format('D d M, h:i A') : null,
        ])->filter()->implode(' · ');
    }

    protected function getHeaderActions(): array
    {
        return [
            LeadActions::call(),
            LeadActions::whatsapp('en'),
            LeadActions::whatsapp('te'),
            LeadActions::quickLog()->after(fn () => $this->refreshFormData(['stage', 'call_back_at', 'demo_at', 'next_follow_up_at', 'lost_reason', 'lost_reason_other', 'notes'])),
            ActionGroup::make([
                Action::make('archive')->label(fn (VeenixLead $record) => $record->archived_at ? 'Restore from archive' : 'Archive')
                    ->icon('heroicon-o-archive-box')->color('gray')->requiresConfirmation()
                    ->action(fn (VeenixLead $record) => $record->update(['archived_at' => $record->archived_at ? null : now()])),
            ]),
        ];
    }
}

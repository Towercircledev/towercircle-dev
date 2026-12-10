<?php

namespace App\Filament\Veenix\Resources\VeenixLeadResource\Pages;

use App\Filament\Veenix\Pages\ImportLeads;
use App\Filament\Veenix\Resources\VeenixLeadResource;
use App\Models\VeenixLead;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListVeenixLeads extends ListRecords
{
    protected static string $resource = VeenixLeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')->label('Import CSV')->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->url(ImportLeads::getUrl()),
            Action::make('export')->label('Export')->icon('heroicon-o-table-cells')->color('gray')
                ->action(function () {
                    $leads = VeenixLead::query()->with('owner')->orderBy('id')->get();

                    return response()->streamDownload(function () use ($leads) {
                        $out = fopen('php://output', 'w');
                        fwrite($out, "\xEF\xBB\xBF");
                        fputcsv($out, ['ID', 'Clinic', 'Type', 'Locality', 'City', 'District', 'State', 'Phone', 'Rating', 'Reviews', 'Priority', 'Stage', 'Owner', 'Next follow-up', 'Call back', 'Demo', 'Source', 'Current software', 'Notes', 'Do not contact', 'Archived']);
                        foreach ($leads as $l) {
                            fputcsv($out, [
                                $l->id, $l->clinic_name, VeenixLead::TYPES[$l->clinic_type] ?? $l->clinic_type, $l->locality, $l->city, $l->district,
                                VeenixLead::STATES[$l->state] ?? $l->state, $l->phone, $l->rating, $l->review_count, $l->priority,
                                VeenixLead::STAGES[$l->stage] ?? $l->stage, $l->owner?->name, $l->next_follow_up_at?->format('Y-m-d H:i'),
                                $l->call_back_at?->format('Y-m-d H:i'), $l->demo_at?->format('Y-m-d H:i'), $l->source,
                                $l->current_software, $l->notes, $l->do_not_contact ? 'yes' : '', $l->archived_at ? 'yes' : '',
                            ]);
                        }
                        fclose($out);
                    }, 'veenix-leads-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
            CreateAction::make()->label('Add lead'),
        ];
    }

    /** Open on "Not contacted": a lead disappears from it as soon as it is contacted, so the next one is always on top. */
    public function getDefaultActiveTab(): string|int|null
    {
        return 'new';
    }

    public function getTabs(): array
    {
        $tab = fn (array $s) => Tab::make()->modifyQueryUsing(fn (Builder $query) => $query->whereIn('stage', $s))
            ->badge(VeenixLead::query()->active()->whereIn('stage', $s)->count() ?: null);

        return [
            'open' => $tab(VeenixLead::OPEN_STAGES)->label('Open'),
            'new' => Tab::make('Not contacted')->modifyQueryUsing(fn (Builder $query) => $query->where('stage', 'new')->where('no_whatsapp', false))
                ->badge(VeenixLead::query()->active()->where('stage', 'new')->where('no_whatsapp', false)->count() ?: null),
            'no_whatsapp' => Tab::make('Not on WhatsApp')->modifyQueryUsing(fn (Builder $query) => $query->where('stage', 'new')->where('no_whatsapp', true))
                ->badge(VeenixLead::query()->active()->where('stage', 'new')->where('no_whatsapp', true)->count() ?: null),
            'contacted' => $tab(['contacted'])->label('Contacted'),
            'talking' => $tab(['replied', 'call_back'])->label('Talking'),
            'demo' => $tab(['demo_booked', 'demo_done'])->label('Demos'),
            'trial' => $tab(['trial'])->label('Trial'),
            'paid' => $tab(['paid'])->label('Paid'),
            'closed' => $tab(['not_now', 'lost'])->label('Not now / lost'),
            'all' => Tab::make('All'),
        ];
    }
}

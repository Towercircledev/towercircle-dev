<?php

namespace App\Filament\Veenix\Resources\VeenixLeadResource\Pages;

use App\Filament\Veenix\Resources\VeenixLeadResource;
use App\Models\VeenixLead;
use App\Services\Veenix\Openers;
use Filament\Resources\Pages\CreateRecord;

class CreateVeenixLead extends CreateRecord
{
    protected static string $resource = VeenixLeadResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $lead = new VeenixLead($data);
        $data['opener_en'] = $data['opener_en'] ?? Openers::make($lead, 'en');
        $data['opener_te'] = $data['opener_te'] ?? Openers::make($lead, 'te');

        return $data;
    }
}

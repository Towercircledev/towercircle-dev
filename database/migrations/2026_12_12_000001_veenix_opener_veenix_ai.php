<?php

use App\Models\Setting;
use App\Models\VeenixLead;
use App\Services\Veenix\Openers;
use Illuminate\Database\Migrations\Migration;

/**
 * Veenix CRM: opener wording: "Veenix AI", "Here's a video", blank line before the link (re-applies the same refresh).
 * Replaces the opener templates in CRM settings and rewrites the opener on leads nobody has contacted yet
 * (stage "new", no call/WhatsApp/visit/email logged). Leads already being worked keep their message.
 */
return new class extends Migration
{
    public function up(): void
    {
        $saved = (array) Setting::get('veenix_crm', []);
        $saved['opener_en_dental'] = Openers::ONE;
        $saved['opener_en_general'] = Openers::ONE;
        Setting::put('veenix_crm', $saved);

        VeenixLead::query()->where('stage', 'new')
            ->whereDoesntHave('activities', fn ($q) => $q->whereIn('type', ['call', 'whatsapp', 'visit', 'email']))
            ->chunkById(500, function ($leads) {
                foreach ($leads as $lead) {
                    $lead->opener_en = Openers::make($lead);
                    $lead->saveQuietly();
                }
            });
    }

    public function down(): void
    {
        // Old wording is not restored.
    }
};

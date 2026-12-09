<?php

namespace Tests\Feature\Veenix;

use App\Models\Setting;
use App\Models\VeenixLead;

class OpenerUpgradeTest extends VeenixCrmTestCase
{
    public function test_upgrade_rewrites_saved_openers_and_drops_telugu(): void
    {
        $lead = VeenixLead::create(['clinic_name' => 'Old', 'opener_en' => 'Hi Doctor. Can I show you a 2-minute video?', 'opener_te' => 'x']);
        Setting::put('veenix_crm', ['opener_en_dental' => 'Hello. Can I show you a 2-minute video?', 'opener_te_dental' => 'x', 'sender_name' => 'Nikhil']);

        $migration = require database_path('migrations/2026_12_09_000004_update_veenix_openers_english_only.php');
        $migration->up();

        $lead->refresh();
        $this->assertSame('Hi Doctor. Can I send you a short video?', $lead->opener_en);
        $this->assertNull($lead->opener_te);
        $this->assertSame('Hello. Can I send you a short video?', Setting::get('veenix_crm.opener_en_dental'));
        $this->assertNull(Setting::get('veenix_crm.opener_te_dental'));
        $this->assertSame('Nikhil', Setting::get('veenix_crm.sender_name'));
    }

    public function test_only_one_whatsapp_button(): void
    {
        $this->actingAs($this->crmUser());
        $lead = VeenixLead::create(['clinic_name' => 'Smile', 'phone' => '9876543210']);
        $this->get($this->crm.'/leads/'.$lead->id.'/edit')->assertOk()->assertDontSee('Telugu')->assertSee('WhatsApp');
    }
}

<?php

namespace Tests\Feature\Veenix;

use App\Models\Setting;
use App\Models\VeenixLead;
use Illuminate\Support\Facades\Http;

class RemindersTest extends VeenixCrmTestCase
{
    public function test_daily_digest_lists_todays_call_backs(): void
    {
        Http::fake();
        $this->travelTo(today()->setTime(9, 0));
        Setting::put('alerts', ['telegram_token' => 't', 'telegram_chat_id' => '1']);
        $owner = $this->crmUser(['name' => 'Nikhil']);
        VeenixLead::create(['clinic_name' => 'Platina Dental Clinic', 'locality' => 'KPHB', 'stage' => 'call_back', 'call_back_at' => today()->setTime(11, 0), 'owner_id' => $owner->id]);
        VeenixLead::create(['clinic_name' => 'Hidden', 'stage' => 'call_back', 'call_back_at' => today()->setTime(11, 0), 'do_not_contact' => true]);

        $this->artisan('tc:daily-digest')->assertSuccessful();

        Http::assertSent(fn ($r) => str_contains($r['text'], 'Veenix CRM – due today: 1')
            && str_contains($r['text'], 'Platina Dental Clinic (KPHB) – Call back')
            && ! str_contains($r['text'], 'Hidden'));
    }

    public function test_callback_alert_is_sent_once(): void
    {
        Http::fake();
        Setting::put('alerts', ['telegram_token' => 't', 'telegram_chat_id' => '1']);
        VeenixLead::create(['clinic_name' => 'Trident Dental', 'stage' => 'call_back', 'call_back_at' => now()->addMinutes(10), 'phone' => '6281988735']);

        $this->artisan('vx:callback-alerts')->expectsOutput('1 alerts sent.')->assertSuccessful();
        $this->artisan('vx:callback-alerts')->expectsOutput('0 alerts sent.')->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r['text'], 'Call back at') && str_contains($r['text'], 'Trident Dental'));
    }
}

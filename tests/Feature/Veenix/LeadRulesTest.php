<?php

namespace Tests\Feature\Veenix;

use App\Filament\Veenix\Actions\LeadActions;
use App\Models\VeenixLead;
use App\Services\Veenix\Openers;
use Illuminate\Validation\ValidationException;

class LeadRulesTest extends VeenixCrmTestCase
{
    protected function lead(array $attrs = []): VeenixLead
    {
        return VeenixLead::create($attrs + ['clinic_name' => 'Danta Vaidhya', 'clinic_type' => 'dental', 'phone' => '90001 14232', 'locality' => 'KPHB', 'city' => 'Hyderabad']);
    }

    public function test_phone_is_normalised_and_mobile_detected(): void
    {
        $l = $this->lead(['phone' => '090001-14232']);
        $this->assertSame('+919000114232', $l->phone);
        $this->assertTrue($l->is_mobile);
        $this->assertFalse($this->lead(['phone' => '+91 40 2980 4422'])->is_mobile);
        $this->assertStringStartsWith('whatsapp://send?phone=919000114232', (string) $l->fresh()->whatsappUrl());
        \App\Models\Setting::put('veenix_crm', ['whatsapp_open' => 'web']);
        $this->assertStringStartsWith('https://web.whatsapp.com/send?phone=919000114232', (string) $l->fresh()->whatsappUrl());
        \App\Models\Setting::put('veenix_crm', ['whatsapp_open' => 'link']);
        $this->assertStringStartsWith('https://wa.me/919000114232', (string) $l->fresh()->whatsappUrl());
    }

    public function test_call_back_needs_a_date_and_time(): void
    {
        $l = $this->lead();
        $this->expectException(ValidationException::class);
        $l->update(['stage' => 'call_back']);
    }

    public function test_call_back_wednesday_shows_on_wednesday(): void
    {
        $this->travelTo(now()->startOfWeek()->setTime(9, 0)); // Monday
        $l = $this->lead();
        $wed = now()->next('Wednesday')->setTime(11, 0);
        $l->update(['stage' => 'call_back', 'call_back_at' => $wed]);

        $this->assertFalse(VeenixLead::dueBy(today())->whereKey($l->id)->exists());
        $this->travelTo($wed->copy()->setTime(8, 0));
        $this->assertTrue(VeenixLead::dueBy(today())->whereKey($l->id)->exists());
        $this->assertStringContainsString('Call back', $l->activities()->first()->body);
    }

    public function test_lost_needs_a_reason_and_not_now_comes_back_in_60_days(): void
    {
        $l = $this->lead();
        try {
            $l->update(['stage' => 'lost']);
            $this->fail('Lost without a reason should be refused');
        } catch (ValidationException) {
            $l->refresh();
        }
        $l->update(['stage' => 'lost', 'lost_reason' => 'price']);
        $this->assertSame('lost', $l->fresh()->stage);

        $n = $this->lead(['phone' => '9876543210']);
        $n->update(['stage' => 'not_now']);
        $this->assertTrue($n->fresh()->next_follow_up_at->isSameDay(now()->addDays(60)));
    }

    public function test_do_not_contact_hides_the_lead(): void
    {
        $l = $this->lead(['next_follow_up_at' => now()]);
        $l->update(['stage' => 'do_not_contact']);
        $this->assertTrue($l->fresh()->do_not_contact);
        $this->assertFalse(VeenixLead::active()->whereKey($l->id)->exists());
    }

    public function test_quick_log_records_the_call_and_sets_the_next_step(): void
    {
        $this->actingAs($this->crmUser());
        $l = $this->lead(['next_follow_up_at' => now()->subDay()]);
        $at = now()->addDays(2)->setTime(11, 0);

        LeadActions::applyLog($l, ['type' => 'call', 'outcome' => 'call_back', 'body' => 'Call Wednesday', 'next' => 'call_back', 'call_back_at' => $at->toDateTimeString()]);

        $l->refresh();
        $this->assertSame('call_back', $l->stage);
        $this->assertTrue($l->call_back_at->equalTo($at));
        $this->assertNull($l->next_follow_up_at, 'the overdue follow-up is done');
        $this->assertSame('call_back', $l->activities()->where('type', 'call')->first()->outcome);

        $fresh = $this->lead(['phone' => '9123456780']);
        LeadActions::applyLog($fresh, ['type' => 'whatsapp', 'next' => 'none']);
        $this->assertSame('contacted', $fresh->fresh()->stage);
    }

    public function test_openers_are_personalised(): void
    {
        $busy = new VeenixLead(['clinic_name' => 'Q Dental Clinic - Kukatpally, Hyderabad', 'clinic_type' => 'dental', 'review_count' => 1829, 'rating' => 5.0]);
        $this->assertStringContainsString('Saw Q Dental Clinic on Google, 1,829 reviews at 5.0★', Openers::make($busy));
        $multi = new VeenixLead(['clinic_name' => 'VIN Multi-Speciality Clinic', 'clinic_type' => 'multi_speciality', 'locality' => 'Miyapur', 'review_count' => 11]);
        $this->assertStringContainsString('We work with clinics around Miyapur.', Openers::make($multi));
        $this->assertStringEndsWith("Worth a look?\nhttps://veenix.in", Openers::make($multi));
        $this->assertStringContainsString('clinic & hospital management software', Openers::make($busy));
    }
}

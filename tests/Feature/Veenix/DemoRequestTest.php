<?php

namespace Tests\Feature\Veenix;

use App\Models\User;
use App\Models\VeenixLead;

class DemoRequestTest extends VeenixCrmTestCase
{
    protected function payload(array $over = []): array
    {
        return $over + [
            'name' => 'Dr. Anil', 'clinic' => 'Smile Dental Care', 'phone' => '98765 43210', 'city' => 'Hyderabad',
            'type' => 'Dental', 'doctors' => '2–3', 'current' => 'Other clinic software',
            'utm_source' => 'google', 'utm_campaign' => 'clinic-software', 'gclid' => 'abc123', '_t' => time() - 30,
        ];
    }

    public function test_demo_request_creates_a_lead_with_source(): void
    {
        $owner = User::factory()->create(['email' => 'nikhil@veenix.in', 'role' => 'admin']);

        $this->postJson($this->crm.'/api/veenix/leads', $this->payload(), ['Origin' => 'https://veenix.in'])
            ->assertOk()->assertJson(['ok' => true])
            ->assertHeader('Access-Control-Allow-Origin', 'https://veenix.in');

        $lead = VeenixLead::first();
        $this->assertSame('Smile Dental Care', $lead->clinic_name);
        $this->assertSame('+919876543210', $lead->phone);
        $this->assertSame('ads', $lead->source);
        $this->assertSame('clinic-software', $lead->utm_campaign);
        $this->assertSame($owner->id, $lead->owner_id);
        $this->assertSame('high', $lead->priority);
        $this->assertSame(3, $lead->doctors_count);
        $this->assertSame('Dr. Anil', $lead->contacts()->first()->name);
        $this->assertTrue(VeenixLead::dueBy(today())->whereKey($lead->id)->exists());
    }

    public function test_plain_form_post_from_the_landing_page_works(): void
    {
        $this->post($this->crm.'/api/veenix/leads', $this->payload(['gclid' => null, 'utm_source' => null]), ['Origin' => 'https://veenix.in', 'Accept' => 'application/json'])
            ->assertOk()->assertHeader('Access-Control-Allow-Origin', 'https://veenix.in');
        $this->assertSame('website_form', VeenixLead::first()->source);
    }

    public function test_repeat_request_adds_a_note_instead_of_a_duplicate(): void
    {
        $this->postJson($this->crm.'/api/veenix/leads', $this->payload(), ['Origin' => 'https://veenix.in'])->assertOk();
        $this->postJson($this->crm.'/api/veenix/leads', $this->payload(['phone' => '+91 9876543210']), ['Origin' => 'https://veenix.in'])->assertOk();
        $this->assertSame(1, VeenixLead::count());
        $this->assertSame(1, VeenixLead::first()->activities()->where('type', 'note')->count());
    }

    public function test_spam_and_other_sites_are_refused(): void
    {
        $this->postJson($this->crm.'/api/veenix/leads', $this->payload(), ['Origin' => 'https://evil.example'])->assertForbidden();
        $this->postJson($this->crm.'/api/veenix/leads', $this->payload(['company_url' => 'x']), ['Origin' => 'https://veenix.in'])->assertOk();
        $this->postJson($this->crm.'/api/veenix/leads', $this->payload(['_t' => time()]), ['Origin' => 'https://veenix.in'])->assertOk();
        $this->postJson($this->crm.'/api/veenix/leads', $this->payload(['phone' => '12345']), ['Origin' => 'https://veenix.in'])->assertStatus(422);
        $this->assertSame(0, VeenixLead::count());
    }

    public function test_preflight_and_other_domain(): void
    {
        $this->call('OPTIONS', $this->crm.'/api/veenix/leads', [], [], [], ['HTTP_ORIGIN' => 'https://www.veenix.in'])
            ->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'https://www.veenix.in');
        $status = $this->postJson('http://localhost/api/veenix/leads', $this->payload())->status();
        $this->assertContains($status, [404, 405], 'the endpoint must not exist on the Towercircle domain');
        $this->assertSame(0, VeenixLead::count());
    }
}

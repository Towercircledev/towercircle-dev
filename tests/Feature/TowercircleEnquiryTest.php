<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Towercircle website enquiry form keeps working alongside the Veenix CRM. */
class TowercircleEnquiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_enquiry_creates_a_lead(): void
    {
        $this->post('http://localhost/enquiry', ['name' => 'Ravi', 'phone' => '98765 43210', '_t' => time() - 10])
            ->assertRedirect(route('thanks'));
        $this->assertSame('9876543210', Lead::first()->phone);
    }

    public function test_bots_are_ignored(): void
    {
        $this->post('http://localhost/enquiry', ['name' => 'Bot', 'phone' => '9876543210', 'company_url' => 'x'])->assertRedirect(route('thanks'));
        $this->post('http://localhost/enquiry', ['name' => 'Fast', 'phone' => '9876543210', '_t' => time()])->assertRedirect(route('thanks'));
        $this->assertSame(0, Lead::count());
    }
}

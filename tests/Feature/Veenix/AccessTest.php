<?php

namespace Tests\Feature\Veenix;

use App\Http\Middleware\VeenixCrmHost;
use App\Models\User;

class AccessTest extends VeenixCrmTestCase
{
    public function test_guest_is_sent_to_the_crm_login(): void
    {
        $this->get($this->crm.'/leads')->assertRedirect($this->crm.'/login');
        $this->get($this->crm.'/')->assertRedirect($this->crm.'/login');
        $this->get($this->crm.'/login')->assertOk()->assertSee('Veenix CRM', false);
    }

    public function test_user_with_veenix_access_can_open_every_crm_screen(): void
    {
        $this->actingAs($this->crmUser());
        foreach (['/today', '/leads', '/leads/create', '/pipeline', '/import', '/settings'] as $path) {
            $this->get($this->crm.$path)->assertOk();
        }
    }

    public function test_towercircle_staff_without_veenix_access_cannot_open_the_crm(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'staff', 'veenix_access' => false]));
        $this->get($this->crm.'/leads')->assertForbidden();
    }

    public function test_veenix_sales_cannot_open_the_towercircle_admin(): void
    {
        $user = User::factory()->create(['role' => 'veenix_sales']);
        $this->assertTrue($user->canUseVeenixCrm());
        $this->actingAs($user)->get('http://localhost/'.config('app.admin_path'))->assertForbidden();
    }

    public function test_towercircle_site_and_admin_do_not_answer_on_the_crm_domain(): void
    {
        $this->get($this->crm.'/about')->assertNotFound();
        $this->get($this->crm.'/'.config('app.admin_path').'/login')->assertNotFound();
        $this->post($this->crm.'/enquiry', ['name' => 'x'])->assertNotFound();
        $this->get($this->crm.'/robots.txt')->assertOk()->assertSee('Disallow: /');
    }

    public function test_livewire_requests_are_allowed_on_the_crm_domain(): void
    {
        $route = collect(app('router')->getRoutes()->getRoutes())->first(fn ($r) => str_ends_with((string) $r->getName(), 'livewire.update'));
        $this->assertNotNull($route);
        $allowed = collect(VeenixCrmHost::ALLOWED_ROUTE_PREFIXES)->contains(fn ($p) => str_starts_with($route->getName(), $p));
        $this->assertTrue($allowed, 'Livewire must work on crm.veenix.in or no form can be submitted');
    }

    public function test_crm_screens_do_not_open_on_the_towercircle_domain(): void
    {
        $this->actingAs($this->crmUser(['role' => 'admin']));
        $this->get('http://localhost/leads')->assertNotFound();
        $this->get('http://localhost/pipeline')->assertNotFound();
    }
}

<?php

namespace Tests\Feature\Veenix;

use App\Filament\Veenix\Pages\FindClinics;
use App\Models\VeenixLead;
use App\Models\VeenixSweepRun;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class FindClinicsPageTest extends VeenixCrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_places.key' => 'test-key']);
    }

    public function test_only_admins_can_open_it(): void
    {
        $this->actingAs($this->crmUser(['role' => 'staff']));
        $this->get($this->crm.'/find-clinics')->assertForbidden();

        $this->actingAs($this->crmUser(['role' => 'admin']));
        $this->get($this->crm.'/find-clinics')->assertOk()->assertSee('Place checks this month');
    }

    public function test_start_queues_a_run_and_the_scheduler_runs_it(): void
    {
        $admin = $this->crmUser(['role' => 'admin']);
        $this->actingAs($admin);
        $this->usePanel();
        config(['veenix_sweep.areas.tiny' => ['name' => 'Tiny', 'state' => 'telangana', 'city' => 'Hyderabad', 'wave' => 0, 'lat' => 17.49, 'lng' => 78.39, 'radius_km' => 0.5, 'cell_km' => 1]]);

        Livewire::test(FindClinics::class)
            ->callAction('start', data: ['area' => 'tiny', 'term_set' => 'dental', 'owner_id' => $admin->id])
            ->assertHasNoActionErrors();
        $run = VeenixSweepRun::first();
        $this->assertSame('queued', $run->status);

        // Starting the same area again while queued is refused.
        Livewire::test(FindClinics::class)->callAction('start', data: ['area' => 'tiny', 'term_set' => 'dental', 'owner_id' => $admin->id]);
        $this->assertSame(1, VeenixSweepRun::count());

        Http::fake(function ($r) {
            if (str_ends_with($r->url(), 'places:searchText')) {
                return Http::response(['places' => [['id' => 'D1']]]);
            }

            return Http::response(str_contains($r->header('X-Goog-FieldMask')[0], 'displayName')
                ? ['id' => 'D1', 'displayName' => ['text' => 'Tooth Care'], 'types' => ['dentist'], 'primaryType' => 'dentist', 'formattedAddress' => 'Miyapur, Hyderabad']
                : ['id' => 'D1', 'nationalPhoneNumber' => '098765 11111', 'userRatingCount' => 40, 'rating' => 4.7]);
        });

        $this->artisan('vx:sweep-queued')->assertSuccessful();

        $run->refresh();
        $this->assertSame('finished', $run->status, (string) $run->message);
        $this->assertSame('done', $run->phase);
        $this->assertSame(1, $run->stats['imported']);
        $this->assertSame(4, $run->requests['search_ids'], 'dental set = 4 terms on 1 square');
        $this->assertSame($admin->id, VeenixLead::first()->owner_id);
        $this->assertSame(1, VeenixSweepRun::usedThisMonth()['details_enterprise']);

        Livewire::test(FindClinics::class)->assertCanSeeTableRecords([$run])->assertSee('1 added to CRM');
    }

    public function test_stop_and_continue(): void
    {
        $this->actingAs($admin = $this->crmUser(['role' => 'admin']));
        $this->usePanel();
        $queued = VeenixSweepRun::create(['area' => 'hyd-test', 'status' => 'queued', 'options' => ['term_set' => 'dental']]);

        Livewire::test(FindClinics::class)->callTableAction('stop', $queued);
        $this->assertSame('stopped', $queued->fresh()->status);

        Livewire::test(FindClinics::class)->callTableAction('continue', $queued);
        $next = VeenixSweepRun::latest('id')->first();
        $this->assertSame('queued', $next->status);
        $this->assertTrue($next->options['find']);
        $this->assertSame('dental', $next->options['term_set']);
    }

    public function test_stuck_run_is_marked_failed_so_it_can_continue(): void
    {
        $stuck = VeenixSweepRun::create(['area' => 'hyd-test', 'status' => 'running']);
        VeenixSweepRun::whereKey($stuck->id)->update(['updated_at' => now()->subHour()]);
        $this->artisan('vx:sweep-queued')->assertSuccessful();
        $this->assertSame('failed', $stuck->fresh()->status);
    }

    public function test_stop_pressed_during_a_run_stops_it(): void
    {
        $run = VeenixSweepRun::create(['area' => 'hyd-test', 'status' => 'queued', 'options' => ['term_set' => 'dental']]);
        Http::fake(function () use ($run) {
            VeenixSweepRun::whereKey($run->id)->update(['status' => 'stopping']);

            return Http::response(['places' => []]);
        });

        $this->artisan('vx:sweep-queued')->assertSuccessful();
        $this->assertSame('stopped', $run->fresh()->status);
        $this->assertStringContainsString('Continue', $run->fresh()->message);
    }
}

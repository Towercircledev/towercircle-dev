<?php

namespace Tests\Feature\Veenix;

use App\Filament\Veenix\Pages\CrmSettings;
use App\Filament\Veenix\Pages\ImportLeads;
use App\Filament\Veenix\Pages\Pipeline;
use App\Filament\Veenix\Pages\Today;
use App\Filament\Veenix\Resources\VeenixLeadResource\Pages\CreateVeenixLead;
use App\Filament\Veenix\Resources\VeenixLeadResource\Pages\EditVeenixLead;
use App\Filament\Veenix\Resources\VeenixLeadResource\Pages\ListVeenixLeads;
use App\Models\Setting;
use App\Models\VeenixLead;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

class ScreensTest extends VeenixCrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->user = $this->crmUser());
        $this->usePanel();
    }

    public function test_add_lead_form_creates_a_lead_with_openers(): void
    {
        Livewire::test(CreateVeenixLead::class)
            ->fillForm([
                'clinic_name' => 'Smile Care', 'clinic_type' => 'dental', 'segment' => 'independent', 'phone' => '9876501234',
                'locality' => 'Miyapur', 'city' => 'Hyderabad', 'state' => 'telangana', 'stage' => 'new', 'priority' => 'high',
                'owner_id' => $this->user->id, 'source' => 'walk_in',
            ])
            ->call('create')->assertHasNoFormErrors();

        $lead = VeenixLead::first();
        $this->assertSame('+919876501234', $lead->phone);
        $this->assertStringContainsString('We work with clinics around Miyapur.', $lead->opener_en);
    }

    public function test_call_back_on_the_form_needs_a_time(): void
    {
        $lead = VeenixLead::create(['clinic_name' => 'A']);
        Livewire::test(EditVeenixLead::class, ['record' => $lead->getKey()])
            ->fillForm(['stage' => 'call_back', 'call_back_at' => null])
            ->call('save')->assertHasFormErrors(['call_back_at' => 'required']);
    }

    public function test_quick_log_from_today_list(): void
    {
        $lead = VeenixLead::create(['clinic_name' => 'Due Clinic', 'phone' => '9000000009', 'owner_id' => $this->user->id, 'next_follow_up_at' => now()->subHour()]);
        $at = now()->addDays(2)->setTime(11, 0);

        Livewire::test(Today::class)
            ->assertCanSeeTableRecords([$lead])
            ->callTableAction('quickLog', $lead, data: ['type' => 'call', 'outcome' => 'answered', 'body' => 'Asked to call Wednesday', 'next' => 'call_back', 'call_back_at' => $at])
            ->assertHasNoTableActionErrors();

        $lead->refresh();
        $this->assertSame('call_back', $lead->stage);
        $this->assertNull($lead->next_follow_up_at);
        Livewire::test(Today::class)->assertCanNotSeeTableRecords([$lead]);
    }

    public function test_leads_list_tabs_filters_and_archive(): void
    {
        $a = VeenixLead::create(['clinic_name' => 'Open One', 'city' => 'Hyderabad']);
        $b = VeenixLead::create(['clinic_name' => 'Paid One', 'stage' => 'paid']);
        $c = VeenixLead::create(['clinic_name' => 'Blocked', 'do_not_contact' => true]);

        Livewire::test(ListVeenixLeads::class)->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b, $c]);
        $d = VeenixLead::create(['clinic_name' => 'Sent One', 'stage' => 'contacted']);
        Livewire::test(ListVeenixLeads::class)->assertCanNotSeeTableRecords([$d]);
        Livewire::test(ListVeenixLeads::class)->set('activeTab', 'contacted')->assertCanSeeTableRecords([$d])->assertCanNotSeeTableRecords([$a]);
        Livewire::test(ListVeenixLeads::class)->set('activeTab', 'paid')->assertCanSeeTableRecords([$b]);
        Livewire::test(ListVeenixLeads::class)->callTableBulkAction('archive', [$a]);
        $this->assertNotNull($a->fresh()->archived_at);
    }

    public function test_calling_filters(): void
    {
        $big = VeenixLead::create(['clinic_name' => 'Big', 'review_count' => 500, 'rating' => 4.7, 'is_mobile' => true, 'locality' => 'Miyapur']);
        $small = VeenixLead::create(['clinic_name' => 'Small', 'review_count' => 10, 'rating' => 3.9, 'is_mobile' => false, 'owner_id' => $this->user->id, 'locality' => 'Ameerpet']);
        $small->activities()->create(['type' => 'call', 'body' => 'x', 'happened_at' => now()->subDay()]);

        $list = fn () => Livewire::test(ListVeenixLeads::class);
        $list()->filterTable('reviews', '100')->assertCanSeeTableRecords([$big])->assertCanNotSeeTableRecords([$small]);
        $list()->filterTable('rating', '4.5')->assertCanSeeTableRecords([$big])->assertCanNotSeeTableRecords([$small]);
        $list()->filterTable('is_mobile', true)->assertCanSeeTableRecords([$big])->assertCanNotSeeTableRecords([$small]);
        $list()->filterTable('contacted', 'never')->assertCanSeeTableRecords([$big])->assertCanNotSeeTableRecords([$small]);
        $list()->filterTable('contacted', 'week')->assertCanSeeTableRecords([$small])->assertCanNotSeeTableRecords([$big]);
        $list()->filterTable('unassigned')->assertCanSeeTableRecords([$big])->assertCanNotSeeTableRecords([$small]);
        $list()->filterTable('locality', ['Miyapur'])->assertCanSeeTableRecords([$big])->assertCanNotSeeTableRecords([$small]);
    }

    public function test_mark_contacted_in_one_tap(): void
    {
        $lead = VeenixLead::create(['clinic_name' => 'Sent', 'phone' => '9948333336']);
        Livewire::test(ListVeenixLeads::class)->callTableAction('markSent', $lead)
            ->assertCanNotSeeTableRecords([$lead]);
        $lead->refresh();
        $this->assertSame('contacted', $lead->stage);
        $this->assertTrue($lead->next_follow_up_at->isSameDay(now()->addDays(2)));
        $this->assertTrue($lead->activities()->where('type', 'whatsapp')->exists());
    }

    public function test_not_on_whatsapp_moves_lead_to_call_list(): void
    {
        $lead = VeenixLead::create(['clinic_name' => 'No WA', 'phone' => '9948333336']);
        Livewire::test(ListVeenixLeads::class)->assertCanSeeTableRecords([$lead])->callTableAction('notOnWhatsapp', $lead);
        $lead->refresh();
        $this->assertTrue($lead->no_whatsapp);
        $this->assertNull($lead->whatsappUrl());
        Livewire::test(ListVeenixLeads::class)->assertCanNotSeeTableRecords([$lead]);
        Livewire::test(ListVeenixLeads::class)->set('activeTab', 'no_whatsapp')->assertCanSeeTableRecords([$lead]);
    }

    public function test_import_page_imports_the_tracker_csv(): void
    {
        $file = UploadedFile::fake()->createWithContent('veenix-tracker.csv', file_get_contents(base_path('tests/Fixtures/veenix-tracker.csv')));

        Livewire::test(ImportLeads::class)
            ->fillForm(['file' => $file, 'source' => 'google_sweep', 'owner_id' => $this->user->id, 'city' => 'Hyderabad', 'state' => 'telangana'])
            ->call('import')->assertHasNoErrors();

        $this->assertSame(30, VeenixLead::count());
        $this->assertSame($this->user->id, VeenixLead::first()->owner_id);
    }

    public function test_pipeline_and_settings(): void
    {
        VeenixLead::create(['clinic_name' => 'Board Clinic', 'stage' => 'demo_booked', 'demo_at' => now()->addDay()]);
        Livewire::test(Pipeline::class)->assertSee('Board Clinic')->assertSee('Demo booked');

        Livewire::test(CrmSettings::class)
            ->set('data.sender_name', 'Veena')->set('data.not_now_days', 45)
            ->call('save')->assertHasNoErrors();
        $this->assertSame('Veena', Setting::get('veenix_crm.sender_name'));
        $this->assertSame(45, VeenixLead::notNowDays());
    }
}

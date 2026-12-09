<?php

namespace Tests\Feature\Veenix;

use App\Models\VeenixLead;
use App\Services\Veenix\LeadImporter;

class ImportTest extends VeenixCrmTestCase
{
    public function test_the_30_tracker_leads_import_once_with_no_duplicates(): void
    {
        $this->actingAs($this->crmUser());
        $file = base_path('tests/Fixtures/veenix-tracker.csv');

        $first = LeadImporter::import($file, ['city' => 'Hyderabad', 'state' => 'telangana', 'source' => 'google_sweep']);
        $this->assertSame(30, $first->rows_read);
        $this->assertSame(30, $first->created_count, json_encode($first->skipped).json_encode($first->errors));
        $this->assertSame(30, VeenixLead::count());

        $lead = VeenixLead::where('clinic_name', 'Danta Vaidhya')->first();
        $this->assertSame('+919000114232', $lead->phone);
        $this->assertSame('dental', $lead->clinic_type);
        $this->assertSame('high', $lead->priority);
        $this->assertSame('Kukatpally', $lead->locality);
        $this->assertSame('Hyderabad', $lead->city);
        $this->assertSame(1741, $lead->review_count);
        $this->assertStringContainsString('Danta Vaidhya', $lead->opener_en);
        $this->assertStringEndsWith('Can I send you a short video?', $lead->opener_en);
        $this->assertSame(0, VeenixLead::whereNull('phone')->where('clinic_name', '!=', 'Vista Dental Studio')->count());

        $again = LeadImporter::import($file, ['city' => 'Hyderabad']);
        $this->assertSame(1, $again->created_count); // Vista Dental Studio has no phone or place ID: imported again but flagged
        $this->assertSame(29, $again->skipped_count);
        $this->assertSame(1, $again->flagged_count);
        $this->assertSame(31, VeenixLead::count());
    }

    public function test_place_id_and_do_not_contact_block_reimport(): void
    {
        $this->actingAs($this->crmUser());
        VeenixLead::create(['clinic_name' => 'Old', 'phone' => '9000000001', 'do_not_contact' => true]);
        VeenixLead::create(['clinic_name' => 'Known', 'google_place_id' => 'ChIJabc', 'phone' => '9000000002']);

        $csv = tempnam(sys_get_temp_dir(), 'vx').'.csv';
        file_put_contents($csv, "\xEF\xBB\xBFname,place_id,nationalPhoneNumber,userRatingCount,state\n"
            ."New Clinic,ChIJnew,9000000003,12,Andhra Pradesh\n"
            ."Known Again,ChIJabc,9111111111,5,\n"
            ."Old Again,,090000-00001,,\n");

        $imp = LeadImporter::import($csv);
        $this->assertSame(1, $imp->created_count);
        $this->assertSame(2, $imp->skipped_count);
        $this->assertSame('Marked Do not contact', collect($imp->skipped)->firstWhere('clinic', 'Old Again')['reason']);
        $this->assertSame('andhra_pradesh', VeenixLead::where('clinic_name', 'New Clinic')->value('state'));
    }

    public function test_file_without_clinic_column_reports_an_error(): void
    {
        $this->actingAs($this->crmUser());
        $csv = tempnam(sys_get_temp_dir(), 'vx').'.csv';
        file_put_contents($csv, "foo,bar\n1,2\n");
        $imp = LeadImporter::import($csv);
        $this->assertSame(0, $imp->created_count);
        $this->assertNotEmpty($imp->errors);
    }
}

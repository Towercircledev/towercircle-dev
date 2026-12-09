<?php

namespace Tests\Feature\Veenix;

use App\Models\VeenixSweepPlace;
use App\Services\Veenix\ClinicSweep;
use App\Services\Veenix\PlacesClient;

/** Real examples from the first Hyderabad test sweep. */
class ClinicRulesTest extends VeenixCrmTestCase
{
    public static function places(): array
    {
        return [
            // kept
            ["Caring hand's clinic", 'medical_clinic', true],
            ['Danta Vaidhya', 'dental_clinic', true],
            ['Mirra Multispeciality Hospital', 'general_hospital', true],
            ["Dr Deepthi's ENT Clinic", 'doctor', true],
            ['NVK Skin Laser and Hair clinic', 'doctor', true],
            ['Yuvaraj physiotherapy services', 'physiotherapist', true],
            ['SV CHILDRENS CLINIC', 'medical_clinic', true],
            ['Swapna Healthcare Miyapur', 'medical_clinic', true],
            ['Anu Neurology and Urology Clinic - Dr Anusha Challa - Dr Randhir Kumar', 'doctor', true],
            ['Smileguard Vibhudha Dentistry Kukatpally', 'dental_clinic', true],
            ['Mahita Fertility & IVF Centre', 'medical_clinic', true],
            ['NOMAD Dermatology & Aesthetics (Kukatpally)', 'skin_care_clinic', true],
            ['Dr. P Padma Laser ENT clinic', 'doctor', true],
            ['Cosmosure Clinic', 'doctor', true],
            ['Surya Dental Hospital and Implant Centre', 'hospital', true],
            // left out
            ['Dr. Hemanth - Ophthalmologist | Maxivision Eye Hospital, Madhapur', 'doctor', false],
            ["Dr. Pillarisetti Naveen Saradhi - Best Pediatric Pulmonologist in Hydernagar | Rainbow Children's Hospital", 'doctor', false],
            ['Dr Chaitanya Kappagantu - Best Consultant Clinical and Interventional Pulmonologist and Sleep Specialist', 'doctor', false],
            ['Dr. Swetha U', 'dentist', false],
            ['VLCC Skincare, Beauty & Wellness Center', 'wellness_center', false],
            ['Dr.Rajendar Byshetty', 'doctor', false],
            ['Dr Divika', 'doctor', false],
            ['Dr Ramesh Vasa Nephrologist , Kidney Transplant Physician in Miyapur', 'doctor', false],
            ['Dr. Muppa Venkata Nishanth', 'doctor', false],
            ['KASTHURI NATURE CURE', 'service', false],
            ['Kerala Ayurvedic Hospital', 'hospital', false],
            ['Sudha Homoeo Clinic', 'hospital', false],
            ['autism little plant Child Development center - speech therapy', 'medical_clinic', false],
            ['Varnam Child Development Centre', 'medical_clinic', false],
            ['Apollo Pharmacy', 'pharmacy', false],
        ];
    }

    public function test_rules_on_real_examples(): void
    {
        foreach (static::places() as [$name, $primary, $keep]) {
            $types = $primary === 'service' ? ['service'] : [$primary, 'health', 'doctor'];
            $why = ClinicSweep::rejectReason(['displayName' => ['text' => $name], 'primaryType' => $primary, 'types' => $types]);
            $this->assertSame($keep, $why === null, $name.' → '.($why ?? 'kept'));
        }
    }

    public function test_recheck_uses_saved_details_and_costs_nothing(): void
    {
        VeenixSweepPlace::create(['place_id' => 'A', 'area' => 'hyd-test', 'status' => 'clinic', 'details' => ['displayName' => ['text' => 'Dr Divika'], 'primaryType' => 'doctor', 'types' => ['doctor']]]);
        VeenixSweepPlace::create(['place_id' => 'B', 'area' => 'hyd-test', 'status' => 'clinic', 'details' => ['displayName' => ['text' => 'Ramesh dental care'], 'primaryType' => 'dental_clinic', 'types' => ['dental_clinic']]]);

        $client = new PlacesClient('k');
        $changed = (new ClinicSweep($client))->recheck('hyd-test');

        $this->assertSame(1, $changed['to_rejected']);
        $this->assertSame('Individual doctor listing', VeenixSweepPlace::find(1)->reason);
        $this->assertSame(0, $client->paidRequests());
        $this->artisan('vx:sweep-recheck hyd-test')->expectsOutputToContain('Clinics waiting to be added: 1')->assertSuccessful();
    }
}

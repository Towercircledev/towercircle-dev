<?php

namespace Tests\Feature\Veenix;

use App\Models\VeenixLead;
use App\Models\VeenixSweepPlace;
use App\Services\Veenix\ClinicSweep;
use App\Services\Veenix\PlacesClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class ClinicSweepTest extends VeenixCrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.google_places.key' => 'test-key',
            'veenix_sweep.areas.tiny' => ['name' => 'Tiny', 'state' => 'telangana', 'city' => 'Hyderabad', 'wave' => 0,
                'lat' => 17.49, 'lng' => 78.39, 'radius_km' => 0.5, 'cell_km' => 1],
        ]);
    }

    protected function place(string $id, string $name, array $types, string $primary): array
    {
        return [
            'id' => $id, 'displayName' => ['text' => $name], 'types' => $types, 'primaryType' => $primary,
            'formattedAddress' => "$name, KPHB Phase 3, Kukatpally, Hyderabad, Telangana 500072",
            'addressComponents' => [
                ['longText' => 'Kukatpally', 'types' => ['sublocality_level_1', 'sublocality']],
                ['longText' => 'Hyderabad', 'types' => ['locality']],
                ['longText' => 'Medchal–Malkajgiri', 'types' => ['administrative_area_level_3']],
                ['longText' => 'Telangana', 'types' => ['administrative_area_level_1']],
            ],
            'location' => ['latitude' => 17.49, 'longitude' => 78.39],
            'googleMapsUri' => 'https://maps.google.com/?cid='.$id, 'businessStatus' => 'OPERATIONAL',
        ];
    }

    protected function fakeGoogle(): void
    {
        $places = [
            'P1' => $this->place('P1', 'Smile Dental Care', ['dentist', 'health'], 'dentist'),
            'P2' => $this->place('P2', 'Apollo Pharmacy', ['pharmacy', 'store'], 'pharmacy'),
            'P3' => $this->place('P3', 'Sri Sai Multi-speciality Clinic and Medicals', ['doctor', 'medical_clinic'], 'medical_clinic'),
            'P4' => $this->place('P4', 'Already Known Dental', ['dentist'], 'dentist'),
        ];
        $contacts = [
            'P1' => ['nationalPhoneNumber' => '090001 14232', 'rating' => 4.9, 'userRatingCount' => 812, 'websiteUri' => 'https://smile.example'],
            'P3' => ['nationalPhoneNumber' => '040 4220 3987', 'rating' => 4.2, 'userRatingCount' => 33],
            'P4' => ['nationalPhoneNumber' => '09111111111'],
        ];

        Http::fake(function (Request $r) use ($places, $contacts) {
            $this->assertSame('test-key', $r->header('X-Goog-Api-Key')[0]);
            if (str_ends_with($r->url(), 'places:searchText')) {
                $this->assertSame('places.id,nextPageToken', $r->header('X-Goog-FieldMask')[0]);

                return Http::response(['places' => array_map(fn ($id) => ['id' => $id], array_keys($places))]);
            }
            $id = basename(parse_url($r->url(), PHP_URL_PATH));
            $mask = $r->header('X-Goog-FieldMask')[0];

            return Http::response($mask === PlacesClient::IDENTIFY_FIELDS ? $places[$id] : ['id' => $id] + ($contacts[$id] ?? []));
        });
    }

    public function test_sweep_finds_identifies_and_adds_only_new_clinics(): void
    {
        $this->fakeGoogle();
        $owner = $this->crmUser(['email' => 'nikhil@veenix.in']);
        VeenixLead::create(['clinic_name' => 'Already Known Dental', 'google_place_id' => 'P4']);

        $run = (new ClinicSweep(new PlacesClient))->run('tiny', ['terms' => ['dentist', 'clinic'], 'owner_id' => $owner->id]);

        $this->assertSame('finished', $run->status, (string) $run->message);
        $this->assertSame(4, $run->stats['ids_found']);
        $this->assertSame(2, $run->stats['clinics']);
        $this->assertSame(1, $run->stats['rejected']);
        $this->assertSame(2, $run->stats['imported']);
        $this->assertSame(1, $run->stats['skipped']);
        // 1 cell × 2 terms of free searches; paid calls only for the 3 unknown places and the 2 clinics.
        $this->assertSame(['search_ids' => 2, 'details_pro' => 3, 'details_enterprise' => 2], $run->requests);

        $smile = VeenixLead::where('google_place_id', 'P1')->first();
        $this->assertSame('Smile Dental Care', $smile->clinic_name);
        $this->assertSame('dental', $smile->clinic_type);
        $this->assertSame('high', $smile->priority);
        $this->assertSame('+919000114232', $smile->phone);
        $this->assertSame('Kukatpally', $smile->locality);
        $this->assertSame('Medchal–Malkajgiri', $smile->district);
        $this->assertSame('telangana', $smile->state);
        $this->assertSame(812, $smile->review_count);
        $this->assertSame('google_sweep', $smile->source);
        $this->assertSame($owner->id, $smile->owner_id);
        $this->assertStringContainsString('Saw Smile Dental Care in Kukatpally on Google, 812 reviews', $smile->opener_en);

        $sai = VeenixLead::where('google_place_id', 'P3')->first();
        $this->assertSame('multi_speciality', $sai->clinic_type);
        $this->assertSame('medium', $sai->priority, 'landline only, so not top of the call list');
        $this->assertSame('rejected', VeenixSweepPlace::where('place_id', 'P2')->value('status'));
    }

    public function test_second_run_pays_for_nothing_already_seen(): void
    {
        $this->fakeGoogle();
        (new ClinicSweep(new PlacesClient))->run('tiny', ['terms' => ['dentist']]);
        $again = (new ClinicSweep(new PlacesClient))->run('tiny', ['terms' => ['dentist']]);

        $this->assertSame(0, $again->stats['new_places']);
        $this->assertSame(0, $again->requests['details_pro'] + $again->requests['details_enterprise']);
        $this->assertSame(3, VeenixLead::count());
    }

    public function test_request_cap_stops_the_run_and_a_rerun_continues(): void
    {
        $this->fakeGoogle();
        $first = (new ClinicSweep(new PlacesClient(maxRequests: 2)))->run('tiny', ['terms' => ['dentist']]);
        $this->assertSame('stopped', $first->status);
        $this->assertSame(0, VeenixLead::count());

        $second = (new ClinicSweep(new PlacesClient))->run('tiny', ['terms' => ['dentist'], 'find' => false]);
        $this->assertSame('finished', $second->status);
        $this->assertSame(3, VeenixLead::count());
    }

    public function test_full_cells_are_split_until_the_minimum_size(): void
    {
        Http::fake(fn (Request $r) => Http::response([
            'places' => array_map(fn ($i) => ['id' => 'X'.md5(json_encode($r->data()).$i)], range(1, 20)),
            'nextPageToken' => 'more',
        ]));
        config(['veenix_sweep.min_cell_km' => 0.3]);
        $run = (new ClinicSweep(new PlacesClient(maxRequests: 0)))->run('tiny', ['terms' => ['dentist']]);

        // 1 km cell → four 0.5 km cells; 0.25 km would be below the minimum, so they are reported instead.
        $this->assertSame(5, $run->stats['cells']);
        $this->assertSame(1, $run->stats['cells_split']);
        $this->assertCount(4, $run->stats['capped_at_min_size']);
    }

    public function test_grid_covers_the_area(): void
    {
        $cells = ClinicSweep::cells(ClinicSweep::area('hyderabad'));
        $this->assertCount(900, $cells);
        $this->assertEqualsWithDelta(17.4 - 22 / 111, min(array_column($cells, 'south')), 0.0001);
        $this->assertEqualsWithDelta(17.4 + 22 / 111, max(array_column($cells, 'north')), 0.0001);
    }

    public function test_command_needs_a_key(): void
    {
        config(['services.google_places.key' => null]);
        $this->artisan('vx:sweep hyd-test')->assertFailed();
        $this->artisan('vx:sweep --list')->assertSuccessful();
    }
}

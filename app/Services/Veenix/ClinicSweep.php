<?php

namespace App\Services\Veenix;

use App\Models\VeenixImport;
use App\Models\VeenixLead;
use App\Models\VeenixSweepPlace;
use App\Models\VeenixSweepRun;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Finds every clinic listed on Google Maps in an area and adds them to the Veenix CRM, in three passes:
 *  1. Find  – ID-only text searches (free) over a grid of cells; a cell that hits Google's 60-result limit is
 *             split into four, so dense areas are not cut short.
 *  2. Identify – name, address and category for each new place (Place Details Pro); non-clinics are dropped.
 *  3. Contact  – phone, website, rating and reviews for real clinics only (Place Details Enterprise), then
 *             the clinic is added as a lead with the usual duplicate checks.
 * Every place is remembered in vx_sweep_places, so a re-run (or a run stopped at the request cap) never pays
 * twice for the same place.
 */
class ClinicSweep
{
    protected $log;

    public function __construct(protected PlacesClient $places, ?callable $log = null)
    {
        $this->log = $log ?? fn (string $m) => null;
    }

    public static function area(string $key): array
    {
        $area = config("veenix_sweep.areas.$key");
        if (! $area) {
            throw new InvalidArgumentException("Unknown area \"$key\". See config/veenix_sweep.php.");
        }

        return $area + ['key' => $key];
    }

    /** Starting grid for an area: [['south','west','north','east','size_km'], …] */
    public static function cells(array $area): array
    {
        $boxes = $area['boxes'] ?? [['lat' => $area['lat'], 'lng' => $area['lng'], 'radius_km' => $area['radius_km']]];
        $size = (float) $area['cell_km'];
        $cells = [];
        foreach ($boxes as $b) {
            $dLat = $b['radius_km'] / 111.0;
            $dLng = $b['radius_km'] / (111.0 * cos(deg2rad($b['lat'])));
            $south = $b['lat'] - $dLat;
            $west = $b['lng'] - $dLng;
            $n = max(1, (int) ceil(2 * $b['radius_km'] / $size));
            $stepLat = 2 * $dLat / $n;
            $stepLng = 2 * $dLng / $n;
            for ($i = 0; $i < $n; $i++) {
                for ($j = 0; $j < $n; $j++) {
                    $cells[] = [
                        'south' => $south + $i * $stepLat, 'north' => $south + ($i + 1) * $stepLat,
                        'west' => $west + $j * $stepLng, 'east' => $west + ($j + 1) * $stepLng,
                        'size_km' => 2 * $b['radius_km'] / $n,
                    ];
                }
            }
        }

        return $cells;
    }

    public static function split(array $c): array
    {
        $midLat = ($c['south'] + $c['north']) / 2;
        $midLng = ($c['west'] + $c['east']) / 2;
        $s = $c['size_km'] / 2;

        return [
            ['south' => $c['south'], 'north' => $midLat, 'west' => $c['west'], 'east' => $midLng, 'size_km' => $s],
            ['south' => $c['south'], 'north' => $midLat, 'west' => $midLng, 'east' => $c['east'], 'size_km' => $s],
            ['south' => $midLat, 'north' => $c['north'], 'west' => $c['west'], 'east' => $midLng, 'size_km' => $s],
            ['south' => $midLat, 'north' => $c['north'], 'west' => $midLng, 'east' => $c['east'], 'size_km' => $s],
        ];
    }

    /**
     * @param  array{terms?: string[], find?: bool, owner_id?: int|null}  $options
     */
    public function run(string $areaKey, array $options = []): VeenixSweepRun
    {
        $area = static::area($areaKey);
        $terms = $options['terms'] ?? config('veenix_sweep.terms');
        $run = VeenixSweepRun::create(['area' => $areaKey, 'status' => 'running']);
        $stats = ['cells' => 0, 'cells_split' => 0, 'capped_at_min_size' => [], 'ids_found' => 0, 'new_places' => 0,
            'clinics' => 0, 'rejected' => 0, 'imported' => 0, 'skipped' => 0, 'no_mobile' => 0];

        try {
            if ($options['find'] ?? true) {
                $this->find($area, $terms, $run, $stats);
            }
            $this->identify($area, $run, $stats);
            $this->contactAndImport($area, $run, $stats, $options['owner_id'] ?? null);
            $run->status = 'finished';
            $run->message = null;
        } catch (RequestCapReached $e) {
            $run->status = 'stopped';
            $run->message = $e->getMessage();
        } catch (\Throwable $e) {
            $run->status = 'failed';
            $run->message = Str::limit($e->getMessage(), 500);
        }

        $stats['capped_at_min_size'] = array_slice($stats['capped_at_min_size'], 0, 50);
        $run->fill([
            'stats' => $stats,
            'requests' => $this->places->counts,
            'estimated_cost_usd' => $this->places->estimatedCostUsd(),
            'finished_at' => now(),
        ])->save();

        return $run;
    }

    /** Pass 1: free ID-only searches over the grid. */
    protected function find(array $area, array $terms, VeenixSweepRun $run, array &$stats): void
    {
        $min = (float) config('veenix_sweep.min_cell_km', 0.3);
        $queue = static::cells($area);
        $seen = [];
        ($this->log)('Searching '.count($queue).' cells × '.count($terms).' terms in '.$area['name'].'…');

        while ($cell = array_shift($queue)) {
            $stats['cells']++;
            $capped = false;
            foreach ($terms as $term) {
                $res = $this->places->searchIds($term, $cell);
                foreach ($res['ids'] as $id) {
                    $seen[$id] = true;
                }
                $capped = $capped || $res['capped'];
            }
            if ($capped) {
                if ($min <= $cell['size_km'] / 2) {
                    $stats['cells_split']++;
                    array_push($queue, ...static::split($cell));
                } else {
                    $stats['capped_at_min_size'][] = round(($cell['south'] + $cell['north']) / 2, 5).','.round(($cell['west'] + $cell['east']) / 2, 5);
                }
            }
            if ($stats['cells'] % 25 === 0) {
                ($this->log)("  {$stats['cells']} cells searched, ".count($seen).' places so far, '.count($queue).' cells left');
            }
        }

        $stats['ids_found'] = count($seen);
        $known = VeenixSweepPlace::whereIn('place_id', array_keys($seen))->pluck('place_id')->flip();
        foreach (array_chunk(array_keys($seen), 500) as $chunk) {
            $rows = [];
            foreach ($chunk as $id) {
                if (! isset($known[$id])) {
                    $rows[] = ['place_id' => $id, 'area' => $area['key'], 'vx_sweep_run_id' => $run->id, 'status' => 'found', 'created_at' => now(), 'updated_at' => now()];
                }
            }
            VeenixSweepPlace::insertOrIgnore($rows);
            $stats['new_places'] += count($rows);
        }
        ($this->log)("Found {$stats['ids_found']} places ({$stats['new_places']} new).");
    }

    /** Pass 2: what is each new place? Keep clinics, drop the rest. */
    protected function identify(array $area, VeenixSweepRun $run, array &$stats): void
    {
        $inCrm = VeenixLead::whereNotNull('google_place_id')->pluck('google_place_id')->flip();

        VeenixSweepPlace::where('area', $area['key'])->where('status', 'found')->orderBy('id')
            ->chunkById(200, function ($chunk) use ($inCrm, &$stats) {
                foreach ($chunk as $place) {
                    if (isset($inCrm[$place->place_id])) {
                        $place->update(['status' => 'skipped', 'reason' => 'Already in CRM']);
                        $stats['skipped']++;

                        continue;
                    }
                    $d = $this->places->details($place->place_id, PlacesClient::IDENTIFY_FIELDS, 'details_pro');
                    $why = static::rejectReason($d);
                    $place->update([
                        'name' => Str::limit((string) data_get($d, 'displayName.text'), 190, ''),
                        'details' => $d,
                        'status' => $why ? 'rejected' : 'clinic',
                        'reason' => $why,
                    ]);
                    $why ? $stats['rejected']++ : $stats['clinics']++;
                }
            });
        ($this->log)("Identified: {$stats['clinics']} clinics, {$stats['rejected']} not clinics.");
    }

    /** Pass 3: phone, rating and reviews for clinics, then add them to the CRM. */
    protected function contactAndImport(array $area, VeenixSweepRun $run, array &$stats, ?int $ownerId): void
    {
        $import = null;

        VeenixSweepPlace::where('area', $area['key'])->where('status', 'clinic')->orderBy('id')
            ->chunkById(200, function ($chunk) use ($area, $run, &$stats, $ownerId, &$import) {
                foreach ($chunk as $place) {
                    $contact = $this->places->details($place->place_id, PlacesClient::CONTACT_FIELDS, 'details_enterprise');
                    $import ??= VeenixImport::create(['file_name' => 'Google sweep: '.$area['name'], 'source' => 'google_sweep']);
                    $run->vx_import_id ??= $import->id;

                    $record = static::record((array) $place->details, $contact, $area);
                    $result = LeadImporter::importRecord($record, [
                        'source' => 'google_sweep', 'owner_id' => $ownerId, 'state' => $area['state'], 'city' => $area['city'],
                    ], $import);

                    if (is_string($result)) {
                        $place->update(['status' => 'skipped', 'reason' => Str::limit($result, 190, '')]);
                        $stats['skipped']++;
                    } else {
                        $place->update(['status' => 'imported', 'reason' => null]);
                        $stats['imported']++;
                        $stats['no_mobile'] += $result->is_mobile ? 0 : 1;
                    }
                }
            });

        if ($import) {
            $import->update([
                'rows_read' => $stats['imported'] + $stats['skipped'],
                'created_count' => VeenixLead::where('vx_import_id', $import->id)->count(),
                'flagged_count' => VeenixLead::where('vx_import_id', $import->id)->where('possible_duplicate', true)->count(),
            ]);
        }
        ($this->log)("Added {$stats['imported']} clinics to the CRM ({$stats['skipped']} already there).");
    }

    /** Null when the place is a clinic we can sell to, otherwise why not. */
    public static function rejectReason(array $d): ?string
    {
        $name = Str::lower((string) data_get($d, 'displayName.text'));
        $types = (array) ($d['types'] ?? []);
        $primary = (string) ($d['primaryType'] ?? '');

        if (($d['businessStatus'] ?? 'OPERATIONAL') === 'CLOSED_PERMANENTLY') {
            return 'Closed permanently';
        }
        if (in_array($primary, config('veenix_sweep.reject_types'), true)) {
            return 'Not a clinic ('.$primary.')';
        }
        if (! array_intersect($types, config('veenix_sweep.clinic_types'))) {
            return 'Not a clinic ('.($primary ?: 'no medical category').')';
        }
        foreach (config('veenix_sweep.reject_name_words') as $w) {
            if (str_contains(' '.$name.' ', $w)) {
                return 'Not a target ("'.trim($w).'" in name)';
            }
        }

        return null;
    }

    /** Builds the lead record (LeadImporter field names) from Google's details. */
    public static function record(array $d, array $contact, array $area): array
    {
        $name = (string) data_get($d, 'displayName.text');
        $lower = Str::lower($name);
        $types = (array) ($d['types'] ?? []);
        $primary = (string) ($d['primaryType'] ?? '');
        $component = function (array $want) use ($d) {
            foreach ($want as $type) {
                foreach ((array) ($d['addressComponents'] ?? []) as $c) {
                    if (in_array($type, (array) ($c['types'] ?? []), true)) {
                        return $c['longText'] ?? $c['shortText'] ?? null;
                    }
                }
            }

            return null;
        };

        $chain = collect(config('veenix_sweep.chains'))->contains(fn ($c) => str_contains($lower, $c));
        $dental = array_intersect($types, ['dentist', 'dental_clinic']) || Str::contains($lower, ['dental', 'dentist', 'tooth', 'teeth', 'smile', 'ortho dent']);
        $hospital = in_array($primary, ['hospital', 'general_hospital'], true) || str_contains($lower, 'hospital');
        $speciality = in_array($primary, ['skin_care_clinic', 'physiotherapist'], true)
            || Str::contains($lower, ['skin', 'derma', 'cosmet', 'hair', 'eye ', 'ent ', 'physio', 'gynec', 'gynaec', 'ortho', 'child', 'paediat', 'pediat', 'fertility', 'ivf', 'diabet']);

        $type = $chain ? 'chain' : ($dental ? 'dental' : ($hospital ? 'small_hospital' : ($speciality ? 'speciality' : 'multi_speciality')));
        $segment = $chain ? 'chain' : ($hospital && ! $dental ? 'hospital' : 'independent');
        $phone = $contact['nationalPhoneNumber'] ?? $contact['internationalPhoneNumber'] ?? '';
        $reviews = (int) ($contact['userRatingCount'] ?? 0);

        $priority = $chain ? 'low' : ($segment === 'hospital' ? 'medium' : 'high');
        if ($priority === 'high' && ! VeenixLead::isMobileNumber(VeenixLead::normalisePhone($phone))) {
            $priority = 'medium';
        }
        $why = match (true) {
            $chain => 'Chain: likely on its own central software',
            $segment === 'hospital' => 'Hospital: pitch OPD, pharmacy & commissions',
            $reviews >= 400 => "Busy clinic ({$reviews} reviews): queue, billing & commissions matter",
            default => 'Independent clinic: good fit for Essential/Clinic plan',
        };
        if (! $phone) {
            $why .= '; no phone on Google';
        }

        return [
            'clinic_name' => $name,
            'clinic_type' => $type,
            'segment' => $segment,
            'locality' => $component(['sublocality_level_1', 'sublocality', 'neighborhood']),
            'city' => $component(['locality']) ?? $area['city'],
            'district' => $component(['administrative_area_level_3', 'administrative_area_level_2']),
            'state' => $component(['administrative_area_level_1']) ?? $area['state'],
            'address' => $d['formattedAddress'] ?? null,
            'maps_url' => $d['googleMapsUri'] ?? null,
            'google_place_id' => $d['id'] ?? null,
            'lat' => data_get($d, 'location.latitude'),
            'lng' => data_get($d, 'location.longitude'),
            'website' => $contact['websiteUri'] ?? null,
            'phone' => $phone,
            'rating' => $contact['rating'] ?? null,
            'review_count' => $reviews ?: null,
            'priority' => $priority,
            'notes' => $why,
        ];
    }
}

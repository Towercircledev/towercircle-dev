<?php

namespace App\Services\Veenix;

use App\Models\VeenixImport;
use App\Models\VeenixLead;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Imports clinics from a CSV: the Google Maps sweep output, the old lead tracker sheet, or any list
 * with similar headings. Headings are matched loosely ("Clinic", "Clinic name", "name" all work).
 *
 * Duplicates: same Google place ID → skipped; same phone → skipped; same clinic name + locality → imported
 * but flagged "possible duplicate". Numbers marked Do not contact are never imported again.
 */
class LeadImporter
{
    /** Our field => headings that mean it (lower case, spaces/underscores ignored). */
    public const ALIASES = [
        'clinic_name' => ['clinic', 'clinicname', 'name', 'businessname'],
        'phone' => ['phone', 'mobile', 'phonenumber', 'contact', 'contactnumber', 'nationalphonenumber', 'internationalphonenumber'],
        'clinic_type' => ['type', 'clinictype', 'category'],
        'segment' => ['segment'],
        'locality' => ['area', 'locality', 'neighbourhood', 'neighborhood'],
        'city' => ['city', 'town'],
        'district' => ['district'],
        'state' => ['state'],
        'address' => ['address', 'formattedaddress', 'fulladdress'],
        'maps_url' => ['mapsurl', 'googlemaps', 'googlemapsurl', 'mapslink', 'googlemapsuri'],
        'google_place_id' => ['placeid', 'googleplaceid', 'placesid'],
        'lat' => ['lat', 'latitude'],
        'lng' => ['lng', 'lon', 'longitude'],
        'website' => ['website', 'websiteuri'],
        'rating' => ['rating', 'googlerating'],
        'review_count' => ['reviews', 'reviewcount', 'userratingcount', 'googlereviews'],
        'priority' => ['priority'],
        'stage' => ['status', 'stage'],
        'next_follow_up_at' => ['nextfollowup', 'followup', 'nextfollowupat'],
        'opener_en' => ['whatsappopener', 'opener', 'openeren', 'opener_en'],
        'opener_te' => ['openerte', 'telugu opener', 'whatsappopenertelugu'],
        'notes' => ['notes', 'whyitfits', 'note', 'remarks'],
        'partner_name' => ['partner', 'referredby'],
    ];

    /** Status words from the old tracker sheet → CRM stages. */
    public const STAGE_WORDS = [
        'notcontacted' => 'new', 'new' => 'new', 'messaged' => 'contacted', 'contacted' => 'contacted',
        'replied' => 'replied', 'callback' => 'call_back', 'demobooked' => 'demo_booked', 'demodone' => 'demo_done',
        'trial' => 'trial', 'paid' => 'paid', 'notinterested' => 'lost', 'lost' => 'lost', 'notnow' => 'not_now',
        'donotcontact' => 'do_not_contact',
    ];

    public const TYPE_WORDS = [
        'dental' => 'dental', 'dentist' => 'dental', 'dentalclinic' => 'dental',
        'multispeciality' => 'multi_speciality', 'multispecialty' => 'multi_speciality', 'polyclinic' => 'multi_speciality',
        'speciality' => 'speciality', 'specialty' => 'speciality', 'specialityclinic' => 'speciality',
        'smallhospital' => 'small_hospital', 'hospital' => 'small_hospital', 'chain' => 'chain',
    ];

    public static function key(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($s)));
    }

    /** Which CSV column feeds which field, from the heading row. */
    public static function mapHeadings(array $headings): array
    {
        $map = [];
        foreach ($headings as $i => $h) {
            $k = static::key((string) $h);
            foreach (static::ALIASES as $field => $aliases) {
                if (! isset($map[$field]) && in_array($k, array_map([static::class, 'key'], $aliases), true)) {
                    $map[$field] = $i;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * @param  array{source?:string,city?:string,district?:string,state?:string,owner_id?:int,file_name?:string,user_id?:int}  $defaults
     */
    public static function import(string $path, array $defaults = []): VeenixImport
    {
        $fh = fopen($path, 'r');
        $first = fgets($fh);
        rewind($fh);
        if ($first !== false && str_starts_with($first, "\xEF\xBB\xBF")) {
            fread($fh, 3); // skip the Excel BOM
        }
        $headings = fgetcsv($fh, escape: '\\') ?: [];
        $map = static::mapHeadings($headings);

        $import = VeenixImport::create([
            'file_name' => $defaults['file_name'] ?? basename($path),
            'source' => $defaults['source'] ?? 'google_sweep',
            'user_id' => $defaults['user_id'] ?? auth()->id(),
        ]);

        $read = $created = $flagged = 0;
        $skipped = $errors = [];

        if (! isset($map['clinic_name'])) {
            $errors[] = ['row' => 1, 'reason' => 'No clinic name column found. Headings: '.implode(', ', $headings)];
        } else {
            $rowNo = 1;
            while (($row = fgetcsv($fh, escape: '\\')) !== false) {
                $rowNo++;
                if (! array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                    continue;
                }
                $read++;
                try {
                    $result = static::importRow($row, $map, $defaults, $import);
                } catch (\Throwable $e) {
                    $errors[] = ['row' => $rowNo, 'reason' => Str::limit($e->getMessage(), 200)];

                    continue;
                }
                if (is_string($result)) {
                    $skipped[] = ['row' => $rowNo, 'clinic' => trim((string) $row[$map['clinic_name']]), 'reason' => $result];
                } else {
                    $created++;
                    $flagged += $result->possible_duplicate ? 1 : 0;
                }
            }
        }
        fclose($fh);

        $import->update([
            'rows_read' => $read, 'created_count' => $created, 'skipped_count' => count($skipped),
            'flagged_count' => $flagged, 'skipped' => $skipped, 'errors' => $errors,
        ]);

        return $import;
    }

    /**
     * Adds one clinic given as [field => value] (same field names as ALIASES keys), with the same
     * duplicate checks as a CSV row. Used by the Google Places sweep. Returns the lead or the skip reason.
     */
    public static function importRecord(array $record, array $defaults, VeenixImport $import): VeenixLead|string
    {
        $map = array_combine(array_keys($record), array_keys($record));

        return static::importRow($record, $map, $defaults, $import);
    }

    /** Returns the new lead, or the reason it was skipped. */
    protected static function importRow(array $row, array $map, array $defaults, VeenixImport $import): VeenixLead|string
    {
        $get = fn (string $f) => isset($map[$f]) ? trim((string) ($row[$map[$f]] ?? '')) : '';

        $name = $get('clinic_name');
        if ($name === '') {
            return 'No clinic name';
        }

        $placeId = $get('google_place_id') ?: null;
        if ($placeId && VeenixLead::where('google_place_id', $placeId)->exists()) {
            return 'Already in CRM (same Google place)';
        }

        $phone = VeenixLead::normalisePhone($get('phone'));
        if ($phone) {
            $existing = VeenixLead::where('phone', $phone)->first();
            if ($existing) {
                return $existing->do_not_contact ? 'Marked Do not contact' : 'Already in CRM (same phone: '.$existing->clinic_name.')';
            }
        }

        $locality = $get('locality') ?: null;
        $possibleDupe = VeenixLead::where('clinic_name', $name)->when($locality, fn ($q) => $q->where('locality', $locality))->exists();

        $stage = static::STAGE_WORDS[static::key($get('stage'))] ?? 'new';
        $type = static::TYPE_WORDS[static::key($get('clinic_type'))] ?? (Str::contains(Str::lower($name), ['dental', 'dent', 'tooth', 'smile']) ? 'dental' : 'multi_speciality');
        $priority = in_array(Str::lower($get('priority')), ['high', 'medium', 'low'], true) ? Str::lower($get('priority')) : 'medium';
        $state = static::key($get('state') ?: (string) ($defaults['state'] ?? 'telangana'));
        $state = match (true) {
            str_contains($state, 'andhra') || $state === 'ap' => 'andhra_pradesh',
            str_contains($state, 'telangana') || $state === 'ts' => 'telangana',
            default => 'other',
        };
        $chain = $get('segment') ? static::key($get('segment')) : null;
        $segment = match (true) {
            $chain === 'chain' || $type === 'chain' => 'chain',
            $chain === 'hospital' || $type === 'small_hospital' => 'hospital',
            default => 'independent',
        };
        $num = fn (string $v) => is_numeric(str_replace(',', '', $v)) ? str_replace(',', '', $v) : null;
        $followUp = null;
        if ($get('next_follow_up_at') !== '') {
            try {
                $followUp = Carbon::parse($get('next_follow_up_at'));
            } catch (\Throwable) {
                $followUp = null;
            }
        }

        $lead = new VeenixLead([
            'clinic_name' => Str::limit($name, 190, ''),
            'clinic_type' => $type,
            'segment' => $segment,
            'locality' => $locality,
            'city' => $get('city') ?: ($defaults['city'] ?? null),
            'district' => $get('district') ?: ($defaults['district'] ?? null),
            'state' => $state,
            'address' => $get('address') ?: null,
            'maps_url' => Str::limit($get('maps_url'), 490, '') ?: null,
            'google_place_id' => $placeId,
            'lat' => $num($get('lat')),
            'lng' => $num($get('lng')),
            'website' => Str::limit($get('website'), 190, '') ?: null,
            'phone' => $phone,
            'rating' => $num($get('rating')),
            'review_count' => $num($get('review_count')) !== null ? (int) $num($get('review_count')) : null,
            'priority' => $priority,
            'source' => $defaults['source'] ?? 'google_sweep',
            'owner_id' => $defaults['owner_id'] ?? auth()->id(),
            'partner_name' => $get('partner_name') ?: null,
            'notes' => $get('notes') ?: null,
            'opener_en' => $get('opener_en') ?: null,
            'opener_te' => $get('opener_te') ?: null,
            'possible_duplicate' => $possibleDupe,
            'vx_import_id' => $import->id,
        ]);

        // Stages that need a date or reason get a sensible one from the import.
        $lead->stage = $stage;
        match ($stage) {
            'call_back' => $lead->call_back_at = $followUp ?? now()->addDay()->setTime(11, 0),
            'demo_booked' => $lead->demo_at = $followUp ?? now()->addDay()->setTime(11, 0),
            'lost' => $lead->lost_reason = 'other',
            default => $lead->next_follow_up_at = $followUp,
        };
        if ($stage === 'lost') {
            $lead->lost_reason_other = 'Imported as: '.$get('stage');
        }

        $lead->opener_en ??= Openers::make($lead, 'en');
        $lead->opener_te ??= Openers::make($lead, 'te');
        $lead->save();

        return $lead;
    }
}

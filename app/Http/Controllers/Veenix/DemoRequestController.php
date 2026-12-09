<?php

namespace App\Http\Controllers\Veenix;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\VeenixLead;
use App\Services\Notify;
use App\Services\Veenix\Openers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * POST https://crm.veenix.in/api/veenix/leads — demo requests from the veenix.in landing page.
 * Only answers on the CRM domain and to the allowed site origins; spam guards as on the Towercircle form.
 */
class DemoRequestController extends Controller
{
    public const SOFTWARE_WORDS = ['None / registers' => 'registers', 'Excel' => 'excel', 'Other clinic software' => 'other'];

    public const TYPE_WORDS = [
        'Dental' => 'dental', 'Multi-speciality' => 'multi_speciality', 'General practice' => 'speciality',
        'Dermatology / cosmetic' => 'speciality', 'Other' => 'speciality',
    ];

    public function store(Request $request): JsonResponse
    {
        $origin = (string) $request->headers->get('Origin');
        if ($origin !== '' && ! in_array(rtrim($origin, '/'), config('app.veenix_form_origins'), true)) {
            return response()->json(['ok' => false], 403);
        }

        // Bots fill the hidden "company_url" field or submit within 2 seconds of the page loading.
        $tooFast = (int) $request->input('_t') > 0 && (time() - (int) $request->input('_t')) < 2;
        if ($request->filled('company_url') || $tooFast) {
            return $this->cors(response()->json(['ok' => true]), $origin);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'clinic' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'regex:/^(\+?91[\s-]?)?0?[6-9]\d{4}[\s-]?\d{5}$/'],
            'city' => ['nullable', 'string', 'max:80'],
            'type' => ['nullable', 'string', Rule::in(array_keys(self::TYPE_WORDS))],
            'doctors' => ['nullable', 'string', 'max:10'],
            'current' => ['nullable', 'string', Rule::in(array_keys(self::SOFTWARE_WORDS))],
            'utm_source' => ['nullable', 'string', 'max:120'],
            'utm_medium' => ['nullable', 'string', 'max:120'],
            'utm_campaign' => ['nullable', 'string', 'max:190'],
            'utm_term' => ['nullable', 'string', 'max:190'],
            'gclid' => ['nullable', 'string', 'max:190'],
            'fbclid' => ['nullable', 'string', 'max:190'],
        ], ['phone.regex' => 'Please enter a valid 10-digit mobile number.']);

        $phone = VeenixLead::normalisePhone($data['phone']);
        $doctors = ['1' => 1, '2–3' => 3, '2-3' => 3, '4–10' => 10, '4-10' => 10, '10+' => 11][$data['doctors'] ?? ''] ?? null;
        $note = "Demo request from veenix.in\nName: {$data['name']}\nDoctors: ".($data['doctors'] ?? '—')."\nCurrent software: ".($data['current'] ?? '—');

        $lead = VeenixLead::where('phone', $phone)->first();
        if ($lead) {
            $lead->activities()->create(['type' => 'note', 'body' => "New demo request on the website\n".$note, 'happened_at' => now()]);
            $lead->update(['next_follow_up_at' => now(), 'archived_at' => null]);
        } else {
            $owner = User::where('email', 'nikhil@veenix.in')->value('id') ?? User::where('role', 'admin')->orderBy('id')->value('id');
            $lead = new VeenixLead([
                'clinic_name' => $data['clinic'],
                'clinic_type' => self::TYPE_WORDS[$data['type'] ?? ''] ?? 'dental',
                'phone' => $phone,
                'city' => $data['city'] ?? null,
                'state' => 'telangana',
                'doctors_count' => $doctors,
                'current_software' => self::SOFTWARE_WORDS[$data['current'] ?? ''] ?? null,
                'priority' => 'high',
                'source' => (! empty($data['gclid']) || ! empty($data['fbclid'])) ? 'ads' : 'website_form',
                'owner_id' => $owner,
                'next_follow_up_at' => now(),
                'notes' => $note,
            ] + array_intersect_key($data, array_flip(['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'gclid', 'fbclid'])));
            $lead->opener_en = Openers::make($lead, 'en');
            $lead->opener_te = Openers::make($lead, 'te');
            $lead->save();
            $lead->contacts()->create(['name' => $data['name'], 'role' => 'owner_doctor', 'phone' => $phone, 'is_decision_maker' => true]);
        }

        if (! $lead->do_not_contact) {
            dispatch(fn () => Notify::team(
                'New Veenix demo request: '.$data['clinic'],
                $note."\nClinic: {$data['clinic']}\nCity: ".($data['city'] ?? '—')."\nPhone: {$phone}\n\nOpen: https://".config('app.veenix_crm_domain').'/leads/'.$lead->id.'/edit'
            ))->afterResponse();
        }

        return $this->cors(response()->json(['ok' => true]), $origin);
    }

    /** Answers the browser's CORS check before it posts. */
    public function preflight(Request $request): Response
    {
        $origin = (string) $request->headers->get('Origin');

        return $this->cors(response('', 204), $origin);
    }

    protected function cors($response, string $origin)
    {
        if (in_array(rtrim($origin, '/'), config('app.veenix_form_origins'), true)) {
            $response->headers->set('Access-Control-Allow-Origin', rtrim($origin, '/'));
            $response->headers->set('Vary', 'Origin');
            $response->headers->set('Access-Control-Allow-Methods', 'POST, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Accept');
            $response->headers->set('Access-Control-Max-Age', '86400');
        }

        return $response;
    }
}

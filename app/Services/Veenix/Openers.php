<?php

namespace App\Services\Veenix;

use App\Models\Setting;
use App\Models\VeenixLead;

/**
 * Personalised first WhatsApp message for a clinic (English).
 * Templates are editable in Veenix CRM → Settings; these are the defaults.
 * Placeholders: {clinic} {area} {reviews} {rating} {sender}
 */
class Openers
{
    public const DEFAULTS = [
        'en_dental' => "Hi Doctor, I'm {sender} from Veenix, a Hyderabad clinic software. {hook} Veenix handles dental charts, GST billing, appointments and doctor commissions in one place, and Veenix AI answers questions like 'who owes money?' instantly. Can I send you a short video?",
        'en_general' => "Hi Doctor, I'm {sender} from Veenix, a Hyderabad clinic software. {hook} Veenix connects appointments, patient records, pharmacy, lab and GST billing for your clinic, with doctor commissions calculated automatically. Can I send you a short video?",
    ];

    /** Old opener wording, replaced on upgrade (see the 2026_12_09_000004 migration). */
    public const OLD_ENDING = 'Can I show you a 2-minute video?';

    public const NEW_ENDING = 'Can I send you a short video?';

    public static function template(string $key): string
    {
        return (string) Setting::get('veenix_crm.opener_'.$key, static::DEFAULTS[$key]);
    }

    public static function make(VeenixLead $lead): string
    {
        $kind = $lead->clinic_type === 'dental' ? 'dental' : 'general';
        $name = static::shortName($lead->clinic_name);
        $area = $lead->locality ?: $lead->city;
        $busy = (int) $lead->review_count >= 400;

        $hook = $busy
            ? "I saw {$name} has ".number_format((int) $lead->review_count)." Google reviews at {$lead->rating}★, clearly a busy practice."
            : "I came across {$name}".($area && ! str_contains(strtolower($name), strtolower($area)) ? " in {$area}" : '').' on Google.';

        return strtr(static::template('en_'.$kind), [
            '{hook}' => $hook,
            '{clinic}' => $name,
            '{area}' => (string) $area,
            '{reviews}' => number_format((int) $lead->review_count),
            '{rating}' => (string) $lead->rating,
            '{sender}' => (string) Setting::get('veenix_crm.sender_name', 'Nikhil'),
        ]);
    }

    /** "Q Dental Clinic - Kukatpally, Hyderabad" → "Q Dental Clinic"; "Platina Dental Clinic | Kphb" → "Platina Dental Clinic". */
    public static function shortName(string $name): string
    {
        $short = trim(preg_split('/\s+[-|–]\s+|\s*\|\s*|,/', $name)[0] ?? $name);
        if (mb_strtoupper($short) === $short && mb_strlen($short) > 4) {
            $short = mb_convert_case(mb_strtolower($short), MB_CASE_TITLE);
        }

        return $short ?: $name;
    }
}

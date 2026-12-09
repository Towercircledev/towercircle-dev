<?php

namespace App\Services\Veenix;

use App\Models\Setting;
use App\Models\VeenixLead;

/**
 * Personalised first WhatsApp message for a clinic, in English or Telugu.
 * Templates are editable in Veenix CRM → Settings; these are the defaults.
 * Placeholders: {clinic} {area} {reviews} {rating} {sender}
 */
class Openers
{
    public const DEFAULTS = [
        'en_dental' => "Hi Doctor, I'm {sender} from Veenix, a Hyderabad clinic software. {hook} Veenix handles dental charts, GST billing, appointments and doctor commissions in one place, and Veenix AI answers questions like 'who owes money?' instantly. Can I show you a 2-minute video?",
        'en_general' => "Hi Doctor, I'm {sender} from Veenix, a Hyderabad clinic software. {hook} Veenix connects appointments, patient records, pharmacy, lab and GST billing for your clinic, with doctor commissions calculated automatically. Can I show you a 2-minute video?",
        'te_dental' => 'నమస్కారం డాక్టర్ గారు, నేను వీనిక్స్ (Veenix) నుండి {sender}, హైదరాబాద్ క్లినిక్ సాఫ్ట్‌వేర్. {clinic} గురించి Google లో చూశాను. Veenix లో డెంటల్ చార్ట్స్, GST బిల్లింగ్, అపాయింట్‌మెంట్స్, డాక్టర్ కమిషన్లు అన్నీ ఒకే చోట ఉంటాయి. 2 నిమిషాల వీడియో పంపమంటారా?',
        'te_general' => 'నమస్కారం డాక్టర్ గారు, నేను వీనిక్స్ (Veenix) నుండి {sender}, హైదరాబాద్ క్లినిక్ సాఫ్ట్‌వేర్. {clinic} గురించి Google లో చూశాను. Veenix లో అపాయింట్‌మెంట్స్, పేషెంట్ రికార్డ్స్, ఫార్మసీ, ల్యాబ్, GST బిల్లింగ్ అన్నీ ఒకే చోట ఉంటాయి, డాక్టర్ కమిషన్లు ఆటోమేటిక్‌గా లెక్కిస్తుంది. 2 నిమిషాల వీడియో పంపమంటారా?',
    ];

    public static function template(string $key): string
    {
        return (string) Setting::get('veenix_crm.opener_'.$key, static::DEFAULTS[$key]);
    }

    public static function make(VeenixLead $lead, string $lang = 'en'): string
    {
        $kind = $lead->clinic_type === 'dental' ? 'dental' : 'general';
        $name = static::shortName($lead->clinic_name);
        $area = $lead->locality ?: $lead->city;
        $busy = (int) $lead->review_count >= 400;

        $hook = $busy
            ? "I saw {$name} has ".number_format((int) $lead->review_count)." Google reviews at {$lead->rating}★, clearly a busy practice."
            : "I came across {$name}".($area && ! str_contains(strtolower($name), strtolower($area)) ? " in {$area}" : '').' on Google.';

        return strtr(static::template($lang.'_'.$kind), [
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

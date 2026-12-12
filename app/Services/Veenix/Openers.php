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
    /** One message for every clinic and hospital (both keys kept so Settings can still split them later). */
    public const ONE = "Hi Doctor, {sender} here from Veenix AI, clinic & hospital management software from Hyderabad.\n{hook}\nVeenix puts appointments, billing, pharmacy, lab and doctor commissions on one screen. And with Veenix AI, just ask \"Who has pending dues?\" or \"Today's collection?\" and get the answer instantly.\nHere's a short video 👇 Worth a look?\nhttps://veenix.in";

    public const DEFAULTS = [
        'en_dental' => self::ONE,
        'en_general' => self::ONE,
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
        $reviews = (int) $lead->review_count;
        $inArea = $area && ! str_contains(strtolower($name), strtolower($area)) ? " in {$area}" : '';

        $hook = $reviews >= 50
            ? "Saw {$name}{$inArea} on Google, ".number_format($reviews)." reviews at ".number_format((float) $lead->rating, 1)."★. Clearly a busy practice!"
            : 'We work with clinics around '.($area ?: 'Hyderabad').'.';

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

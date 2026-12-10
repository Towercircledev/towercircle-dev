<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** A clinic we are selling Veenix to (Veenix CRM at crm.veenix.in). Table vx_leads. */
class VeenixLead extends Model
{
    protected $table = 'vx_leads';

    public const STAGES = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'replied' => 'Replied',
        'call_back' => 'Call back',
        'demo_booked' => 'Demo booked',
        'demo_done' => 'Demo done',
        'trial' => 'Trial',
        'paid' => 'Paid',
        'not_now' => 'Not now',
        'lost' => 'Lost',
        'do_not_contact' => 'Do not contact',
    ];

    /** Stages that are still being worked. */
    public const OPEN_STAGES = ['new', 'contacted', 'replied', 'call_back', 'demo_booked', 'demo_done', 'trial'];

    public const STAGE_COLORS = [
        'new' => 'gray', 'contacted' => 'info', 'replied' => 'info', 'call_back' => 'warning',
        'demo_booked' => 'primary', 'demo_done' => 'primary', 'trial' => 'warning', 'paid' => 'success',
        'not_now' => 'gray', 'lost' => 'danger', 'do_not_contact' => 'danger',
    ];

    public const TYPES = [
        'dental' => 'Dental', 'multi_speciality' => 'Multi-speciality', 'speciality' => 'Speciality clinic',
        'small_hospital' => 'Small hospital', 'chain' => 'Chain',
    ];

    public const SEGMENTS = ['independent' => 'Independent', 'chain' => 'Chain', 'hospital' => 'Hospital'];

    public const STATES = ['telangana' => 'Telangana', 'andhra_pradesh' => 'Andhra Pradesh', 'other' => 'Other'];

    public const PRIORITIES = ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];

    public const SOURCES = [
        'google_sweep' => 'Google Maps sweep', 'website_form' => 'Website form', 'whatsapp' => 'WhatsApp',
        'referral' => 'Referral', 'walk_in' => 'Walk-in / visit', 'ads' => 'Ads', 'partner' => 'Partner', 'other' => 'Other',
    ];

    public const SOFTWARE = [
        'none' => 'None', 'registers' => 'Registers / paper', 'excel' => 'Excel', 'kivihealth' => 'KiviHealth',
        'practo' => 'Practo', 'hextgen' => 'HextGen', 'other' => 'Other',
    ];

    public const PLANS = ['essential' => 'Essential', 'clinic' => 'Clinic', 'professional' => 'Professional', 'unknown' => 'Not sure'];

    public const LOST_REASONS = [
        'price' => 'Price', 'happy_with_current' => 'Happy with current software', 'no_need' => 'No need',
        'no_response' => 'No response', 'chose_competitor' => 'Chose a competitor', 'other' => 'Other',
    ];

    protected $guarded = ['id'];

    /** Same defaults as the table, so a new lead knows its stage before it is saved. */
    protected $attributes = [
        'stage' => 'new', 'priority' => 'medium', 'clinic_type' => 'dental', 'segment' => 'independent',
        'state' => 'telangana', 'source' => 'other', 'do_not_contact' => false, 'possible_duplicate' => false, 'is_mobile' => false, 'no_whatsapp' => false,
    ];

    protected $casts = [
        'is_mobile' => 'boolean',
        'no_whatsapp' => 'boolean',
        'do_not_contact' => 'boolean',
        'possible_duplicate' => 'boolean',
        'rating' => 'float',
        'stage_changed_at' => 'datetime',
        'next_follow_up_at' => 'datetime',
        'call_back_at' => 'datetime',
        'demo_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (VeenixLead $lead) {
            if ($lead->isDirty('phone')) {
                $lead->phone = static::normalisePhone($lead->phone);
                $lead->is_mobile = static::isMobileNumber($lead->phone);
            }

            if (! $lead->isDirty('stage')) {
                return;
            }

            $errors = [];
            switch ($lead->stage) {
                case 'call_back':
                    if (! $lead->call_back_at) {
                        $errors['call_back_at'] = 'Pick the date and time they asked you to call back.';
                    }
                    break;
                case 'demo_booked':
                    if (! $lead->demo_at) {
                        $errors['demo_at'] = 'Pick the demo date and time.';
                    }
                    break;
                case 'lost':
                    if (! $lead->lost_reason) {
                        $errors['lost_reason'] = 'Choose why this lead was lost.';
                    }
                    break;
                case 'not_now':
                    if (! $lead->isDirty('next_follow_up_at') || ! $lead->next_follow_up_at) {
                        $lead->next_follow_up_at = now()->addDays(static::notNowDays())->setTime(11, 0);
                    }
                    break;
                case 'do_not_contact':
                    $lead->do_not_contact = true;
                    $lead->next_follow_up_at = null;
                    $lead->call_back_at = null;
                    break;
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            $lead->stage_changed_at = now();
        });

        static::updated(function (VeenixLead $lead) {
            if ($lead->wasChanged('stage')) {
                $from = static::STAGES[$lead->getOriginal('stage')] ?? $lead->getOriginal('stage');
                $to = static::STAGES[$lead->stage] ?? $lead->stage;
                $extra = match ($lead->stage) {
                    'call_back' => ' ('.$lead->call_back_at?->format('D d M, h:i A').')',
                    'demo_booked' => ' ('.$lead->demo_at?->format('D d M, h:i A').')',
                    'lost' => ' – '.(static::LOST_REASONS[$lead->lost_reason] ?? $lead->lost_reason).($lead->lost_reason_other ? ': '.$lead->lost_reason_other : ''),
                    'not_now' => ' – follow up '.$lead->next_follow_up_at?->format('d M Y'),
                    default => '',
                };
                Activity::log($lead, 'system', "Stage: {$from} → {$to}{$extra}");
            }
        });
    }

    public static function notNowDays(): int
    {
        return (int) Setting::get('veenix_crm.not_now_days', 60);
    }

    /** "+91 90001 14232", "09000114232", "9000114232" → "+919000114232". Landlines keep their digits with +91. */
    public static function normalisePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '91') && strlen($digits) >= 12) {
            $digits = substr($digits, 2);
        }
        $digits = ltrim($digits, '0');

        return '+91'.$digits;
    }

    public static function isMobileNumber(?string $phone): bool
    {
        return (bool) preg_match('/^\+91[6-9]\d{9}$/', (string) $phone);
    }

    public function whatsappUrl(): ?string
    {
        if (! $this->is_mobile || $this->no_whatsapp) {
            return null;
        }
        $text = $this->opener_en;

        $phone = ltrim($this->phone, '+');
        $q = $text ? '&text='.rawurlencode($text) : '';

        return match (static::whatsappOpenMode()) {
            'app' => 'whatsapp://send?phone='.$phone.$q,
            'web' => 'https://web.whatsapp.com/send?phone='.$phone.$q,
            default => 'https://wa.me/'.$phone.($text ? '?text='.rawurlencode($text) : ''),
        };
    }

    /** How the WhatsApp button opens: app (WhatsApp app, no in-between page), web (WhatsApp Web), link (wa.me page). */
    public static function whatsappOpenMode(): string
    {
        $mode = ((array) \App\Models\Setting::get('veenix_crm', []))['whatsapp_open'] ?? 'app';

        return in_array($mode, ['app', 'web', 'link'], true) ? $mode : 'app';
    }

    public function telUrl(): ?string
    {
        return $this->phone ? 'tel:'.$this->phone : null;
    }

    public function areaLabel(): string
    {
        return collect([$this->locality, $this->city])->filter()->unique()->implode(', ');
    }

    /** Leads still being worked: not archived, not do-not-contact. */
    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('archived_at')->where('do_not_contact', false);
    }

    /** Leads with something due up to the end of the given day: call-back, follow-up or demo. */
    public function scopeDueBy(Builder $q, $day): Builder
    {
        $end = $day->copy()->endOfDay();

        return $q->active()->where(fn ($w) => $w->where('call_back_at', '<=', $end)
            ->orWhere('next_follow_up_at', '<=', $end)
            ->orWhere('demo_at', '<=', $end));
    }

    /** The earliest thing due on this lead, for sorting the Today list. */
    public function dueAt(): ?Carbon
    {
        return collect([$this->call_back_at, $this->next_follow_up_at, $this->demo_at])->filter()->sort()->first();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(VeenixContact::class, 'vx_lead_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'vx_lead_id');
    }

    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject')->latest('happened_at');
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(VeenixImport::class, 'vx_import_id');
    }
}

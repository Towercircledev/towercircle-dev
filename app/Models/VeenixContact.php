<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person at a Veenix lead's clinic: owner doctor, manager, receptionist… */
class VeenixContact extends Model
{
    protected $table = 'vx_contacts';

    public const ROLES = [
        'owner_doctor' => 'Owner doctor', 'doctor' => 'Doctor', 'manager' => 'Manager',
        'receptionist' => 'Receptionist', 'other' => 'Other',
    ];

    protected $guarded = ['id'];

    protected $casts = ['is_decision_maker' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (VeenixContact $c) {
            foreach (['phone', 'whatsapp'] as $f) {
                if ($c->isDirty($f)) {
                    $c->{$f} = VeenixLead::normalisePhone($c->{$f});
                }
            }
        });
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(VeenixLead::class, 'vx_lead_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One CSV import into the Veenix CRM, with what was created and what was skipped. */
class VeenixImport extends Model
{
    protected $table = 'vx_imports';

    protected $guarded = ['id'];

    protected $casts = ['skipped' => 'array', 'errors' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(VeenixLead::class, 'vx_import_id');
    }
}

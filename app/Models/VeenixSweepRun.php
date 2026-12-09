<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One run of the Google Places clinic sweep (php artisan vx:sweep). */
class VeenixSweepRun extends Model
{
    protected $table = 'vx_sweep_runs';

    protected $guarded = ['id'];

    protected $casts = [
        'stats' => 'array', 'requests' => 'array', 'options' => 'array',
        'finished_at' => 'datetime', 'started_at' => 'datetime', 'estimated_cost_usd' => 'float',
    ];

    public const STATUSES = [
        'queued' => 'Waiting to start', 'running' => 'Running', 'stopping' => 'Stopping…',
        'stopped' => 'Stopped', 'finished' => 'Finished', 'failed' => 'Failed',
    ];

    public const PHASES = [
        'find' => 'Searching the map', 'identify' => 'Checking which places are clinics',
        'contact' => 'Getting phone numbers and adding to CRM', 'done' => 'Done',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function areaName(): string
    {
        return config("veenix_sweep.areas.{$this->area}.name", $this->area);
    }

    /** Paid Google lookups used this calendar month by all sweeps, per SKU. */
    public static function usedThisMonth(): array
    {
        $used = ['details_pro' => 0, 'details_enterprise' => 0];
        foreach (static::query()->where('created_at', '>=', now()->startOfMonth())->pluck('requests') as $r) {
            foreach ($used as $k => $v) {
                $used[$k] += (int) (($r ?? [])[$k] ?? 0);
            }
        }

        return $used;
    }

    /** One-line progress for the CRM page. */
    public function progressLine(): string
    {
        $s = $this->stats ?? [];

        return match ($this->phase) {
            'find' => ($s['cells'] ?? 0).' map squares searched · '.($s['ids_found'] ?? 0).' places found'.(($s['cells_left'] ?? 0) ? ' · '.$s['cells_left'].' squares left' : ''),
            'identify' => ($s['clinics'] ?? 0).' clinics, '.($s['rejected'] ?? 0).' not clinics, of '.($s['to_check'] ?? 0).' places',
            'contact', 'done' => ($s['imported'] ?? 0).' added to CRM, '.($s['skipped'] ?? 0).' already there'.(isset($s['to_check']) && $this->phase === 'contact' ? ' (of '.$s['to_check'].' clinics)' : ''),
            default => '—',
        };
    }
}

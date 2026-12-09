<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One run of the Google Places clinic sweep (php artisan vx:sweep). */
class VeenixSweepRun extends Model
{
    protected $table = 'vx_sweep_runs';

    protected $guarded = ['id'];

    protected $casts = ['stats' => 'array', 'requests' => 'array', 'finished_at' => 'datetime', 'estimated_cost_usd' => 'float'];
}
